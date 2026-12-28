<?php

namespace Tests\Feature;

use App\Models\Screening;
use App\Services\ScreeningService;
use Database\Seeders\ScreeningSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScreeningSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_complete_screenings_for_each_risk_level_idempotently(): void
    {
        $this->seed(ScreeningSeeder::class);
        $this->seed(ScreeningSeeder::class);

        $screenings = Screening::query()->orderBy('result')->get();

        $this->assertCount(3, $screenings);
        $this->assertEqualsCanonicalizing(
            ['Risiko Rendah', 'Risiko Sedang', 'Risiko Tinggi'],
            $screenings->pluck('result')->all()
        );
        $this->assertCount(30, $screenings->first()->answers);
        $this->assertSame('test@example.com', $screenings->first()->user->email);

        $screenings->each(function (Screening $screening): void {
            $this->assertSame(
                $screening->result,
                app(ScreeningService::class)->calculateResult($screening->answers)['result']
            );
        });
    }
}
