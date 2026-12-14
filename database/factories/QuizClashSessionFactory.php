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
            'question_seconds' => 100,
            'result_seconds' => 20,
        ];
    }

    public function startingAt(\DateTimeInterface $startsAt): static
    {
        return $this->state(['starts_at' => $startsAt]);
    }

    public function withQuestions(): static
    {
        return $this->afterCreating(function (QuizClashSession $session): void {
            foreach (range(1, QuizClashSession::QUESTION_COUNT) as $position) {
                QuizClashQuestion::factory()->create([
                    'quiz_clash_session_id' => $session->id,
                    'position' => $position,
                ]);
            }
        });
    }
}
