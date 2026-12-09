<?php

namespace App\Games\Verifiers;

use App\Games\Contracts\Verifier;
use App\Games\VerificationResult;
use App\Models\Round;

/**
 * Book Swipe: replays the seeded book sequence (the same RNG as
 * resources/games/word-search/generator.js; keep both in step) and checks every swipe
 * against it. The verified score is recomputed from the moves (see points()).
 */
class BookSwipeVerifier implements Verifier
{
    public const OT_COUNT = 39;

    public const BOOK_COUNT = 66;

    /** Seconds, used when the game has no config.time_limit. Keep in step with index.js. */
    public const DEFAULT_TIME_LIMIT = 180;

    /** Keep in step with index.js. */
    public const CORRECT_POINTS = 10;

    public const WRONG_POINTS = -10;

    public const EXPIRED_POINTS = -2;

    public const STREAK_BONUS = 2;

    public const STREAK_CAP = 10;

    /** Books never appear faster than this (index.js MIN_SPAWN_MS), so book n cannot be swiped before n * this. */
    public const MIN_SPAWN_MS = 800;

    /** A human cannot resolve books faster than this, on average or in a burst. */
    public const MIN_MS_PER_MOVE = 250;

    public const BURST_MOVES = 4;

    public const BURST_MS = 600;

    public const MAX_MOVES = 400;

    public const NETWORK_ALLOWANCE_MS = 5000;

    public const TIMER_SLACK_MS = 2000;

    public const LATE_SUBMIT_GRACE_MS = 15000;

    private const MASK = 0xFFFFFFFF;

    private int $state = 0;

    public function verify(Round $round, int $score, int $durationMs, ?array $moves, ?string $layoutSeed = null, ?int $elapsedMs = null): VerificationResult
    {
        $timeLimitMs = (int) ($round->game->config['time_limit'] ?? self::DEFAULT_TIME_LIMIT) * 1000;
        if ($elapsedMs !== null && $elapsedMs > $timeLimitMs + self::LATE_SUBMIT_GRACE_MS) {
            return VerificationResult::flag("Submitted {$elapsedMs}ms after start, past the time limit.");
        }

        $moves ??= [];
        if ($score > 0 && $moves === []) {
            return VerificationResult::flag('Score claimed without any moves.');
        }
        if (count($moves) > self::MAX_MOVES) {
            return VerificationResult::flag('Too many moves.');
        }

        $maxN = -1;
        foreach ($moves as $move) {
            if (is_array($move) && is_int($move['n'] ?? null)) {
                $maxN = max($maxN, $move['n']);
            }
        }
        $sequence = $this->sequence((string) $round->seed, min($maxN + 1, self::MAX_MOVES * 4));

        $outcomes = [];
        $times = [];
        $seen = [];
        $prevT = 0;
        foreach ($moves as $i => $move) {
            $label = 'Move '.($i + 1);
            $t = is_array($move) ? ($move['t'] ?? null) : null;
            if (! is_int($t) || $t < $prevT || $t > $durationMs) {
                return VerificationResult::flag("{$label} has an impossible time.");
            }
            $prevT = $t;
            if ($t > $timeLimitMs + self::TIMER_SLACK_MS) {
                return VerificationResult::flag("{$label} is after the time limit.");
            }

            $n = $move['n'] ?? null;
            $d = $move['d'] ?? null;
            if (! is_int($n) || $n < 0 || ! isset($sequence[$n]) || ! in_array($d, ['l', 'r', 'x'], true)) {
                return VerificationResult::flag("{$label} is not a book in this round.");
            }
            if (isset($seen[$n])) {
                return VerificationResult::flag('The same book was swiped twice.');
            }
            $seen[$n] = true;
            if ($n > intdiv($t, self::MIN_SPAWN_MS)) {
                return VerificationResult::flag("{$label} swipes a book before it could have appeared.");
            }

            $isOldTestament = $sequence[$n] < self::OT_COUNT;
            $outcomes[] = $d === 'x' ? 'x' : (($d === 'l') === $isOldTestament ? 'c' : 'w');
            $times[] = $t;
        }

        $count = count($outcomes);
        $swipes = count(array_filter($outcomes, fn (string $o): bool => $o !== 'x'));
        if ($durationMs < $swipes * self::MIN_MS_PER_MOVE) {
            return VerificationResult::flag("{$swipes} swipes in {$durationMs}ms is implausibly fast.");
        }
        for ($i = self::BURST_MOVES - 1; $i < $count; $i++) {
            if ($times[$i] - $times[$i - self::BURST_MOVES + 1] < self::BURST_MS && $outcomes[$i] !== 'x') {
                return VerificationResult::flag(self::BURST_MOVES.' swipes were made at almost the same instant.');
            }
        }

        $claimable = self::points($outcomes);
        if ($score > $claimable) {
            return VerificationResult::flag("Claimed {$score} points but the moves earn {$claimable}.");
        }

        return VerificationResult::verified($claimable);
    }

    /**
     * Mirrors scoreFor() in index.js. A correct swipe earns 10 plus 2 per correct swipe
     * already in the streak (up to 10); a wrong swipe costs 10 and an expired book 2, and
     * both end the streak. Never below zero.
     *
     * @param  list<string>  $outcomes  'c' correct, 'w' wrong, 'x' expired
     */
    public static function points(array $outcomes): int
    {
        $points = 0;
        $streak = 0;
        foreach ($outcomes as $outcome) {
            if ($outcome === 'c') {
                $points += self::CORRECT_POINTS + self::STREAK_BONUS * min($streak, self::STREAK_CAP);
                $streak++;
            } else {
                $points += $outcome === 'w' ? self::WRONG_POINTS : self::EXPIRED_POINTS;
                $streak = 0;
            }
        }

        return max(0, $points);
    }

    /** @return list<int> */
    public function livePuzzleIds(): array
    {
        return [];
    }

    public function puzzleKey(string $seed, ?int $puzzleId = null): string
    {
        return implode(',', $this->sequence($seed, 40));
    }

    /**
     * Book indexes (0-38 Old Testament, 39-65 New Testament) in the order they spawn.
     * Every book appears once per shuffled cycle of all 66, so none repeats until the cycle is used up.
     *
     * @return list<int>
     */
    public function sequence(string $seed, int $length): array
    {
        $this->seedRng($seed);
        $books = [];
        while (count($books) < $length) {
            $cycle = range(0, self::BOOK_COUNT - 1);
            for ($i = self::BOOK_COUNT - 1; $i > 0; $i--) {
                $j = $this->int($i + 1);
                [$cycle[$i], $cycle[$j]] = [$cycle[$j], $cycle[$i]];
            }
            if ($books !== [] && $cycle[0] === $books[array_key_last($books)]) {
                [$cycle[0], $cycle[1]] = [$cycle[1], $cycle[0]];
            }
            array_push($books, ...$cycle);
        }

        return array_slice($books, 0, $length);
    }

    private function seedRng(string $seed): void
    {
        $a = 0x811C9DC5;
        $units = unpack('v*', mb_convert_encoding($seed, 'UTF-16LE', 'UTF-8')) ?: [];
        foreach ($units as $unit) {
            $a = $this->imul($a ^ $unit, 0x01000193);
        }
        $this->state = $a;
    }

    private function nextU32(): int
    {
        $this->state = ($this->state + 0x6D2B79F5) & self::MASK;
        $t = $this->state;
        $t = $this->imul($t ^ ($t >> 15), $t | 1);
        $t = ($t ^ (($t + $this->imul($t ^ ($t >> 7), $t | 61)) & self::MASK)) & self::MASK;

        return ($t ^ ($t >> 14)) & self::MASK;
    }

    private function int(int $n): int
    {
        return ($this->nextU32() * $n) >> 32;
    }

    private function imul(int $a, int $b): int
    {
        $a &= self::MASK;
        $b &= self::MASK;

        return (($a * ($b & 0xFFFF)) + ((($a * ($b >> 16)) & 0xFFFF) << 16)) & self::MASK;
    }
}
