<?php

namespace App\Services;

use App\Models\User;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

class UserScreeningExcelExport
{
    /**
     * Download all non-admin users and their screening answers as an XLSX workbook.
     */
    public function download(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $workbookPath = $this->createWorkbook();

            try {
                readfile($workbookPath);
            } finally {
                unlink($workbookPath);
            }
        }, 'data-skrining.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function createWorkbook(): string
    {
        $worksheetPath = tempnam(sys_get_temp_dir(), 'screening-sheet-');
        $workbookPath = tempnam(sys_get_temp_dir(), 'screening-book-');

        if ($worksheetPath === false || $workbookPath === false) {
            throw new RuntimeException('File sementara untuk export Excel tidak dapat dibuat.');
        }

        try {
            $this->writeWorksheet($worksheetPath);

            $archive = new ZipArchive;
            if ($archive->open($workbookPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('File export Excel tidak dapat dibuat.');
            }

            $archive->addFromString('[Content_Types].xml', $this->contentTypesXml());
            $archive->addFromString('_rels/.rels', $this->rootRelationshipsXml());
            $archive->addFromString('xl/workbook.xml', $this->workbookXml());
            $archive->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelationshipsXml());
            $archive->addFromString('xl/styles.xml', $this->stylesXml());
            $archive->addFile($worksheetPath, 'xl/worksheets/sheet1.xml');
            $archive->close();

            return $workbookPath;
        } catch (\Throwable $exception) {
            if (file_exists($workbookPath)) {
                unlink($workbookPath);
            }

            throw $exception;
        } finally {
            if (file_exists($worksheetPath)) {
                unlink($worksheetPath);
            }
        }
    }

    private function writeWorksheet(string $path): void
    {
        $handle = fopen($path, 'wb');
        if ($handle === false) {
            throw new RuntimeException('Worksheet Excel tidak dapat ditulis.');
        }

        $questions = $this->questions();
        $headers = [
            'Tanggal Skrining', 'Nama', 'Email', 'NIK', 'Jenis Kelamin', 'Tanggal Lahir', 'No. Telepon', 'Hasil Risiko',
        ];

        foreach ($questions as $question) {
            $headers[] = $question['id'].': '.$question['question'];
        }

        $rowNumber = 1;

        try {
            fwrite($handle, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>');
            fwrite($handle, '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><cols>');

            $columnWidths = [24, 32, 20, 18, 16, 22, 22, 20, ...array_fill(0, count($questions), 42)];
            foreach ($columnWidths as $index => $width) {
                $column = $index + 1;
                fwrite($handle, '<col min="'.$column.'" max="'.$column.'" width="'.$width.'" customWidth="1"/>');
            }

            fwrite($handle, '</cols><sheetData>');
            $this->writeRow($handle, $rowNumber++, $headers, true);

            User::query()
                ->where('role', '!=', 'admin')
                ->with(['detail', 'screenings' => fn ($query) => $query->oldest()])
                ->orderBy('user_id')
                ->chunkById(100, function ($users) use ($handle, &$rowNumber, $questions): void {
                    foreach ($users as $user) {
                        $userData = [
                            $user->name,
                            $user->email,
                            $user->detail?->nik,
                            $user->detail?->jenis_kelamin,
                            $user->detail?->tgl_lahir?->format('Y-m-d'),
                            $user->detail?->no_telepon,
                        ];

                        if ($user->screenings->isEmpty()) {
                            $this->writeRow($handle, $rowNumber++, ['', ...$userData, '', ...array_fill(0, count($questions), '')]);

                            continue;
                        }

                        foreach ($user->screenings as $screening) {
                            $screeningData = [
                                $screening->created_at?->locale('id')->translatedFormat('d F Y'),
                                $screening->result,
                            ];
                            $answersByQuestion = [];

                            foreach ($screening->answers ?? [] as $answer) {
                                $questionId = $this->normalizeQuestionId((string) ($answer['question_id'] ?? ''));
                                $answersByQuestion[$questionId] = $answer['answer'] ?? '';
                            }

                            $questionAnswers = array_map(
                                fn (array $question): mixed => $answersByQuestion[$question['id']] ?? '',
                                $questions
                            );

                            $this->writeRow($handle, $rowNumber++, [$screeningData[0], ...$userData, $screeningData[1], ...$questionAnswers]);
                        }
                    }
                }, 'user_id');

            fwrite($handle, '</sheetData><autoFilter ref="A1:'.$this->columnName(count($headers)).($rowNumber - 1).'"/></worksheet>');
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  resource  $handle
     * @param  array<int, mixed>  $values
     */
    private function writeRow($handle, int $rowNumber, array $values, bool $header = false): void
    {
        fwrite($handle, '<row r="'.$rowNumber.'">');

        foreach (array_values($values) as $index => $value) {
            fwrite($handle, '<c r="'.$this->columnName($index + 1).$rowNumber.'" t="inlineStr"'.($header ? ' s="1"' : '').'><is><t xml:space="preserve">');
            fwrite($handle, $this->escapeXml((string) ($value ?? '')));
            fwrite($handle, '</t></is></c>');
        }

        fwrite($handle, '</row>');
    }

    private function questions(): array
    {
        $questionData = json_decode(file_get_contents(resource_path('data/screening_questions.json')), true);

        return array_map(
            fn (array $question): array => [
                'id' => (string) ($question['id'] ?? ''),
                'question' => (string) ($question['question'] ?? ''),
            ],
            $questionData['questions'] ?? []
        );
    }

    private function normalizeQuestionId(string $questionId): string
    {
        return 'Q'.preg_replace('/[^0-9]/', '', $questionId);
    }

    private function columnName(int $number): string
    {
        $name = '';

        while ($number > 0) {
            $number--;
            $name = chr(($number % 26) + 65).$name;
            $number = intdiv($number, 26);
        }

        return $name;
    }

    private function escapeXml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_COMPAT, 'UTF-8');
    }

    private function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
    }

    private function rootRelationshipsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private function workbookXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="Data Pengguna dan Skrining" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
    }

    private function workbookRelationshipsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    private function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2"><font><sz val="11"/><name val="Arial"/></font><font><b/><sz val="11"/><name val="Arial"/></font></fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }
}
