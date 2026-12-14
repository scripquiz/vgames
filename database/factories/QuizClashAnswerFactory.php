<?php

namespace Database\Factories;

use App\Models\QuizClashAnswer;
use App\Models\QuizClashPlayer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuizClashAnswer>
 */
class QuizClashAnswerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'quiz_clash_player_id' => QuizClashPlayer::factory(),
            'quiz_clash_session_id' => fn (array $attrs) => QuizClashPlayer::find($attrs['quiz_clash_player_id'])->quiz_clash_session_id,
            'position' => 1,
            'choice' => 1,
            'response_ms' => 5000,
            'points' => 0,
        ];
    }
}
