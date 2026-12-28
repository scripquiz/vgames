<?php

namespace Database\Factories;

use App\Enums\QuizClashStatus;
use App\Models\QuizClashQuestion;
use App\Models\QuizClashSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuizClashSession>
 */
class QuizClashSessionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->words(3, true),
            'starts_at' => now()->addHour(),
            'status' => QuizClashStatus::Scheduled,
            'max_players' => 100,
            'question_seconds' => 50,
            'result_seconds' => 22,
        ];
    }

    public function startingAt(\DateTimeInterface $startsAt): static
    {
        return $this->state(['starts_at' => $startsAt]);
    }

    public function withQuestions(int $count = QuizClashSession::MIN_QUESTIONS): static
    {
        return $this->afterCreating(function (QuizClashSession $session) use ($count): void {
            foreach (range(1, $count) as $position) {
                QuizClashQuestion::factory()->create([
                    'quiz_clash_session_id' => $session->id,
                    'position' => $position,
                ]);
            }
        });
    }
}
