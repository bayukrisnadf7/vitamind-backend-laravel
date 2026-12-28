<?php

namespace Database\Seeders;

use App\Models\Screening;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class ScreeningSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $user = User::firstOrCreate(
            ['email' => 'test@example.com'],
            [
                'name' => 'Test User',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
            ]
        );

        $questionData = json_decode(
            file_get_contents(resource_path('data/screening_questions.json')),
            true
        );
        $questions = $questionData['questions'] ?? [];

        foreach ([
            'low' => 'Risiko Rendah',
            'medium' => 'Risiko Sedang',
            'high' => 'Risiko Tinggi',
        ] as $riskLevel => $result) {
            $answers = [];

            foreach ($questions as $index => $question) {
                $options = $question['options'] ?? [];
                if ($options === []) {
                    continue;
                }

                $scores = array_column($options, 'score');
                $minimumScore = min($scores);
                $maximumScore = max($scores);
                $targetScore = match ($riskLevel) {
                    'low' => $minimumScore,
                    'high' => $maximumScore,
                    default => ($index % 2 === 0) ? $maximumScore : $minimumScore,
                };
                $selectedOption = collect($options)->first(
                    fn (array $option): bool => (float) $option['score'] === (float) $targetScore
                );

                $answers[] = [
                    'question_id' => $question['id'],
                    'answer' => $selectedOption['value'],
                ];
            }

            Screening::updateOrCreate(
                ['skrining_id' => match ($riskLevel) {
                    'low' => '00000000-0000-4000-8000-000000000001',
                    'medium' => '00000000-0000-4000-8000-000000000002',
                    default => '00000000-0000-4000-8000-000000000003',
                }],
                [
                    'user_id' => $user->user_id,
                    'answers' => $answers,
                    'result' => $result,
                ]
            );
        }
    }
}
