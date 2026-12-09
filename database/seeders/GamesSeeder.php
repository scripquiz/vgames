<?php

namespace Database\Seeders;

use App\Enums\ScoreRule;
use App\Enums\SortDirection;
use App\Games\Verifiers\NameSearchVerifier;
use App\Games\Verifiers\WordSearchVerifier;
use App\Models\Game;
use Illuminate\Database\Seeder;

/**
 * Registers the games that ship with the site. Safe to re-run: existing rows
 * are matched by slug, and admin edits to other games are left alone.
 */
class GamesSeeder extends Seeder
{
    public function run(): void
    {
        Game::updateOrCreate(['slug' => 'word-search'], [
            'name' => 'Word Search',
            'description' => 'Find every hidden word in the grid before the clock runs out. Words run in any direction, including backwards and diagonally.',
            'active' => true,
            'sort_direction' => SortDirection::Desc,
            'score_rule' => ScoreRule::First,
            'attempts_per_round' => 1,
            'config' => ['time_limit' => 300],
            'verifier' => WordSearchVerifier::class,
        ]);

        Game::updateOrCreate(['slug' => 'name-search'], [
            'name' => 'Name Search',
            'description' => 'Find JESUS, CHRIST and ten more Bible names hidden in the grid. Longer names score more, and finding them all earns a point for every second left.',
            'active' => true,
            'sort_direction' => SortDirection::Desc,
            'score_rule' => ScoreRule::First,
            'attempts_per_round' => 1,
            'config' => ['time_limit' => 300],
            'verifier' => NameSearchVerifier::class,
        ]);
    }
}
