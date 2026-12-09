<?php

namespace App\Games\Contracts;

use App\Games\VerificationResult;
use App\Models\Round;

/**
 * Server-side check of a submitted score (PLAN.md §5). Implementations live in
 * app/Games/Verifiers/<Slug>Verifier.php and either replay the moves from the
 * round's seed (puzzles) or check plausibility bounds (action games).
 */
interface Verifier
{
    /**
     * @param  array<mixed>|null  $moves  the client's moves payload
     * @param  string|null  $layoutSeed  the play session's own seed, for games that vary the layout per attempt
     * @param  int|null  $elapsedMs  time since the play session started, by the server's clock
     */
    public function verify(Round $round, int $score, int $durationMs, ?array $moves, ?string $layoutSeed = null, ?int $elapsedMs = null): VerificationResult;

    /** Identifies the puzzle a seed produces: seeds with the same key ask for the same words. */
    public function puzzleKey(string $seed, ?int $puzzleId = null): string;

    /**
     * Ids of the fixed puzzles a Live round can be given, so none repeats until
     * all have been used. Empty for games that build every puzzle from the seed.
     *
     * @return list<int>
     */
    public function livePuzzleIds(): array;
}
