<?php

namespace Database\Factories;

use App\Models\Quiz;
use App\Models\QuizQuestion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuizQuestion>
 */
class QuizQuestionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'quiz_id' => Quiz::factory(),
            'position' => 1,
            'type' => QuizQuestion::SINGLE,
            'question' => fake()->sentence().'?',
            'options' => ['A', 'B', 'C', 'D'],
            'answer' => 1,
            'points_weight' => 1,
        ];
    }

    public function trueFalse(bool $answer = true): static
    {
        return $this->state([
            'type' => QuizQuestion::TRUE_FALSE,
            'options' => null,
            'answer' => $answer,
            'points_weight' => 0.5,
        ]);
    }

    /**
     * @param  list<int>  $answer
     */
    public function multi(array $answer = [0, 2]): static
    {
        return $this->state(['type' => QuizQuestion::MULTI, 'answer' => $answer]);
    }

    public function number(int $answer = 40): static
    {
        return $this->state(['type' => QuizQuestion::NUMBER, 'options' => null, 'answer' => $answer]);
    }
}
