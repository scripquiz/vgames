<?php

namespace Database\Factories;

use App\Models\Game;
use App\Models\Round;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * Default state: a round that is live right now (started an hour ago, 24h long).
 *
 * @extends Factory<Round>
 */
class RoundFactory extends Factory
{
    public function definition(): array
    {
        $starts = now()->subHour()->startOfMinute();

        return [
            'game_id' => Game::factory(),
            'play_date' => fake()->unique()->dateTimeBetween('-5 years', '+5 years')->format('Y-m-d'),
            'seed' => bin2hex(random_bytes(8)),
            'starts_at' => $starts,
            'ends_at' => $starts->copy()->addDay(),
            'leaderboard_until' => null,
            'finalized_at' => null,
        ];
    }

    public function between(Carbon $starts, Carbon $ends): static
    {
        return $this->state(fn () => ['starts_at' => $starts, 'ends_at' => $ends]);
    }

    public function ended(): static
    {
        return $this->state(function () {
            $ends = now()->subMinute()->startOfMinute();

            return ['starts_at' => $ends->copy()->subDay(), 'ends_at' => $ends];
        });
    }

    public function upcoming(): static
    {
        return $this->state(function () {
            $starts = now()->addHour()->startOfMinute();

            return ['starts_at' => $starts, 'ends_at' => $starts->copy()->addDay()];
        });
    }
}
