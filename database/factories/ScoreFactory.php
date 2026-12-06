<?php

namespace Database\Factories;

use App\Models\PlaySession;
use App\Models\Round;
use App\Models\Score;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Creates its own PlaySession so the one-score-per-session constraint holds.
 *
 * @extends Factory<Score>
 */
class ScoreFactory extends Factory
{
    public function definition(): array
    {
        return [
            'round_id' => Round::factory(),
            'user_id' => User::factory()->approved(),
            'play_session_id' => fn (array $attrs) => PlaySession::query()->create([
                'round_id' => $attrs['round_id'],
                'user_id' => $attrs['user_id'],
                'token_hash' => hash('sha256', Str::random(40)),
                'started_at' => now()->subMinutes(5),
                'submitted_at' => now(),
                'ip_hash' => hash('sha256', 'factory-ip'),
                'user_agent_hash' => hash('sha256', 'factory-ua'),
            ])->id,
            'score' => fake()->numberBetween(0, 1000),
            'duration_ms' => fake()->numberBetween(5_000, 120_000),
            'payload' => null,
            'verified' => false,
            'flagged' => false,
            'flag_reason' => null,
        ];
    }

    public function flagged(string $reason = 'test'): static
    {
        return $this->state(fn () => ['flagged' => true, 'flag_reason' => $reason]);
    }
}
