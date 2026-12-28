<?php

namespace Tests\Feature;

use App\Models\Screening;
use App\Models\User;
use App\Models\UserDetail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class AdminUserExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_export_all_users_with_profile_and_screening_answers_to_xlsx(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['name' => 'Export Test User', 'email' => 'export@example.com']);
        $userWithoutScreening = User::factory()->create(['name' => 'No Screening User']);
        UserDetail::factory()->create([
            'user_id' => $user->user_id,
            'nik' => '1234567890123456',
            'jenis_kelamin' => 'Perempuan',
            'no_telepon' => '081234567890',
        ]);
        $screening = Screening::create([
            'user_id' => $user->user_id,
            'answers' => [
                ['question_id' => 'Q1', 'answer' => 'Ya'],
                ['question_id' => 'Q2', 'answer' => 'Tidak menikah dan tidak tinggal dengan pasangan'],
            ],
            'result' => 'Risiko Sedang',
        ]);
        $screening->forceFill([
            'created_at' => now()->setDate(2026, 12, 12)->setTime(15, 32),
        ])->save();
        Screening::create([
            'user_id' => $user->user_id,
            'answers' => [
                ['question_id' => 'Q3', 'answer' => 'Ya, lebih dari satu'],
            ],
            'result' => 'Risiko Tinggi',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.screenings.export'));

        $response->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertHeader('content-disposition', 'attachment; filename=data-user-dan-skrining.xlsx');

        $archivePath = tempnam(sys_get_temp_dir(), 'user-export-test-');
        file_put_contents($archivePath, $response->streamedContent());

        try {
            $archive = new ZipArchive;
            $this->assertSame(true, $archive->open($archivePath));
            $worksheet = $archive->getFromName('xl/worksheets/sheet1.xml');
            $archive->close();

            $this->assertIsString($worksheet);
            $this->assertStringContainsString('Export Test User', $worksheet);
            $this->assertStringContainsString('export@example.com', $worksheet);
            $this->assertStringContainsString('1234567890123456', $worksheet);
            $this->assertStringContainsString('Risiko Sedang', $worksheet);
            $this->assertStringContainsString('<c r="A2"', $worksheet);
            $this->assertStringContainsString('12 Desember 2026', $worksheet);
            $this->assertStringContainsString('Q1: Apakah dalam 1 tahun terakhir ini anda pernah pergi jauh dari rumah sampai lebih dari 1 bulan ?', $worksheet);
            $this->assertStringContainsString('Q2: Apakah anda menikah atau hidup dengan seseorang yang telah berhubungan seksual denganmu ?', $worksheet);
            $this->assertStringContainsString('Tidak menikah dan tidak tinggal dengan pasangan', $worksheet);
            $this->assertStringContainsString('Ya, lebih dari satu', $worksheet);
            $this->assertStringContainsString('No Screening User', $worksheet);
            $this->assertStringNotContainsString('ID Pengguna', $worksheet);
            $this->assertStringNotContainsString('ID Skrining', $worksheet);
            $this->assertStringNotContainsString($user->user_id, $worksheet);
            $this->assertStringNotContainsString($screening->skrining_id, $worksheet);
            $this->assertStringNotContainsString($admin->email, $worksheet);
            $this->assertSame(4, substr_count($worksheet, '<row r='));
        } finally {
            unlink($archivePath);
        }
    }
}
