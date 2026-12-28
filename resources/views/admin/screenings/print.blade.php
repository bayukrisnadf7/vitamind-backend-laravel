<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        body {
            color: #172033;
            font-family: Arial, sans-serif;
            margin: 32px auto;
            max-width: 900px;
            padding: 0 24px;
        }

        header {
            align-items: center;
            border-bottom: 2px solid #0f766e;
            display: flex;
            justify-content: center;
            margin-bottom: 24px;
            padding-bottom: 16px;
            position: relative;
            text-align: center;
        }

        h1, h2, p {
            margin: 0;
        }

        h1 {
            font-size: 22px;
        }

        .muted {
            color: #64748b;
            font-size: 12px;
            margin-top: 5px;
        }

        .summary {
            margin-bottom: 24px;
        }

        .summary h2 {
            font-size: 18px;
            margin-bottom: 12px;
        }

        .summary-grid {
            display: grid;
            gap: 12px 24px;
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .label {
            color: #64748b;
            display: block;
            font-size: 11px;
            margin-bottom: 4px;
            text-transform: uppercase;
        }

        table {
            border-collapse: collapse;
            width: 100%;
        }

        th, td {
            border: 1px solid #cbd5e1;
            padding: 9px 10px;
            text-align: left;
            vertical-align: top;
        }

        th {
            background: #f1f5f9;
            font-size: 12px;
        }

        td {
            font-size: 12px;
        }

        .category {
            color: #0f766e;
            font-size: 10px;
            margin-top: 4px;
        }

        .print-button {
            background: #0f766e;
            border: 0;
            border-radius: 6px;
            color: white;
            cursor: pointer;
            position: absolute;
            right: 0;
            padding: 10px 16px;
        }

        .print-content {
            padding: 0;
        }

        @media print {
            @page {
                margin: 0;
            }

            body {
                margin: 0;
                max-width: none;
                padding: 0;
            }

            .print-content {
                box-decoration-break: clone;
                -webkit-box-decoration-break: clone;
                padding: 12mm 14mm;
            }

            .print-button {
                display: none;
            }

            tr {
                break-inside: avoid;
            }
        }
    </style>
</head>

<body>
    <main class="print-content">
        <header>
            <div>
                <h1>Hasil Skrining Vitamind</h1>
                <p class="muted">Laporan hasil dan jawaban kuesioner responden</p>
            </div>
            <button class="print-button" type="button" onclick="window.print()">Cetak Laporan</button>
        </header>

        <section class="summary">
            <div class="summary-grid">
                <div><span class="label">Nama</span>{{ $screening->user->name ?? '-' }}</div>
                <div><span class="label">Email</span>{{ $screening->user->email ?? '-' }}</div>
                <div><span class="label">Tanggal Skrining</span>{{ $screening->created_at->locale('id')->translatedFormat('d F Y, H:i') }} WIB</div>
                <div><span class="label">Hasil Risiko</span><strong>{{ $screening->result ?? 'Belum tersedia' }}</strong></div>
                @if ($screening->user?->detail?->nik)
                    <div><span class="label">NIK</span>{{ $screening->user->detail->nik }}</div>
                @endif
            </div>
        </section>

        <h2 style="font-size: 16px; margin-bottom: 10px">Rincian Jawaban Kuesioner</h2>
        <table>
            <thead>
                <tr>
                    <th style="width: 7%">No.</th>
                    <th style="width: 48%">Pertanyaan</th>
                    <th>Jawaban Responden</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($detailedAnswers as $index => $item)
                    <tr>
                        <td>{{ $index + 1 }}</td>
                        <td>{{ $item['question'] }}</td>
                        <td>{{ $item['user_answer'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3">Tidak ada rekaman jawaban kuesioner.</td></tr>
                @endforelse
            </tbody>
        </table>
    </main>

    <script>
        window.addEventListener('load', () => window.print());
    </script>
</body>

</html>
