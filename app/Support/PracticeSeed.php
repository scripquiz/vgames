<?php

namespace App\Support;

use App\Models\Game;
use Carbon\CarbonImmutable;

/**
 * A fresh seed for unranked play, whose puzzle is neither the live round's nor
 * the next one's. Practice therefore never reveals what a Live attempt will ask.
 */
class PracticeSeed
{
    private const TRIES = 20;

    public static function for(Game $game, CarbonImmutable $now): string
    {
        $verifier = $game->verifierInstance();
        // The live round (if any) and the one after it.
        $rounds = $game->rounds()->where('ends_at', '>', $now)->orderBy('starts_at')->limit(2)->get(['seed', 'puzzle_id']);
        $taken = $verifier ? $rounds->map(fn ($round) => $verifier->puzzleKey((string) $round->seed, $round->puzzle_id))->all() : [];

        $seed = bin2hex(random_bytes(8));
        for ($i = 1; $verifier && $i < self::TRIES && in_array($verifier->puzzleKey($seed), $taken, true); $i++) {
            $seed = bin2hex(random_bytes(8));
        }

        return $seed;
    }
}
