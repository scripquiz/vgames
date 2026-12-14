<?php

namespace Database\Factories;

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
}
