<?php

namespace App\Games;

/**
 * Outcome of a Verifier. "verified" means the score was proven (e.g. replayed);
 * "flag" means it is suspicious and must be reviewed before it counts.
 * A recomputed score, when given, replaces the client's claim.
 */
final readonly class VerificationResult
{
    public function __construct(
        public bool $verified,
        public bool $flag = false,
        public ?string $reason = null,
        public ?int $score = null,
    ) {}

    public static function verified(?int $score = null): self
    {
        return new self(verified: true, score: $score);
    }

    /** Plausible, but not proven. */
    public static function unverified(): self
    {
        return new self(verified: false);
    }

    public static function flag(string $reason): self
    {
        return new self(verified: false, flag: true, reason: $reason);
    }
}
