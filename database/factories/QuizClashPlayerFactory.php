<?php

namespace Database\Factories;

use App\Models\QuizClashPlayer;
use App\Models\QuizClashSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuizClashPlayer>
 */
class QuizClashPlayerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'quiz_clash_session_id' => QuizClashSession::factory(),
            'user_id' => User::factory(),
            'score' => 0,
            'total_ms' => 0,
            'joined_at' => now(),
        ];
    }
}
