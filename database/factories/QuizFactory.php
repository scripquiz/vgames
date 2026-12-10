<?php

namespace Database\Factories;

use App\Models\Quiz;
use App\Models\QuizQuestion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Quiz>
 */
class QuizFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->numerify('######'),
            'title' => fake()->words(3, true),
            'active' => true,
        ];
    }

    /**
     * Ten single-choice questions, positions 1 to 10.
     */
    public function withQuestions(int $count = Quiz::QUESTION_COUNT): static
    {
        return $this->afterCreating(function (Quiz $quiz) use ($count): void {
            foreach (range(1, $count) as $position) {
                QuizQuestion::factory()->for($quiz)->create(['position' => $position]);
            }
        });
    }

    public function inactive(): static
    {
        return $this->state(['active' => false]);
    }
}
