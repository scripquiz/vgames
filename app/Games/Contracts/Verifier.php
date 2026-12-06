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
     */
    public function verify(Round $round, int $score, int $durationMs, ?array $moves): VerificationResult;
}
