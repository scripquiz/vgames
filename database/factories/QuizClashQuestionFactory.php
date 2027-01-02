<?php

namespace Database\Factories;

use App\Enums\QuizClashQuestionType;
use App\Models\QuizClashQuestion;
use App\Models\QuizClashSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuizClashQuestion>
 */
class QuizClashQuestionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'quiz_clash_session_id' => QuizClashSession::factory(),
            'position' => 1,
            'question' => fake()->sentence().'?',
            'options' => ['Alpha', 'Beta', 'Gamma', 'Delta'],
            'correct_index' => 1,
            'explanation' => fake()->sentence(),
        ];
    }

    /**
     * A True / False question whose correct answer is "True".
     */
    public function trueFalse(): static
    {
        return $this->state(fn (): array => [
            'type' => QuizClashQuestionType::TrueFalse,
            'options' => ['True', 'False'],
            'correct_index' => 0,
        ]);
    }

    /**
     * A put-in-order question; options are stored in the correct order.
     */
    public function order(): static
    {
        return $this->state(fn (): array => [
            'type' => QuizClashQuestionType::Order,
            'options' => ['Genesis', 'Exodus', 'Leviticus', 'Numbers'],
            'correct_index' => 0,
        ]);
    }

    /**
     * A pick-all-that-apply question whose correct options are the first and third.
     */
    public function pickAll(): static
    {
        return $this->state(fn (): array => [
            'type' => QuizClashQuestionType::PickAll,
            'options' => ['Matthew', 'Acts', 'John', 'Romans'],
            'correct_index' => 0,
            'correct_indexes' => [0, 2],
        ]);
    }

    /**
     * A match question; matches[n] is the right side of options[n].
     */
    public function matchPairs(): static
    {
        return $this->state(fn (): array => [
            'type' => QuizClashQuestionType::MatchPairs,
            'options' => ['Noah', 'David', 'Moses', 'Solomon'],
            'matches' => ['Built the ark', 'Defeated Goliath', 'Parted the Red Sea', 'Built the temple'],
            'correct_index' => 0,
        ]);
    }
}
