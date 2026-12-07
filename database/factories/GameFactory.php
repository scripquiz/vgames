<?php

namespace Database\Factories;

use App\Enums\ScoreRule;
use App\Enums\SortDirection;
use App\Models\Game;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Game>
 */
class GameFactory extends Factory
{
    public function definition(): array
    {
        $name = Str::title(fake()->unique()->words(2, true));

        return [
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'name' => $name,
            'description' => fake()->sentence(),
            'active' => true,
            'sort_direction' => SortDirection::Desc,
            'attempts_per_round' => 1,
            'score_rule' => ScoreRule::First,
            'config' => [],
            'verifier' => null,
        ];
    }

    public function ascending(): static
    {
        return $this->state(fn () => ['sort_direction' => SortDirection::Asc]);
    }

    public function firstAttemptCounts(): static
    {
        return $this->state(fn () => ['score_rule' => ScoreRule::First]);
    }
}
