<?php

namespace App\Games\Verifiers;

use App\Games\Contracts\Verifier;
use App\Games\VerificationResult;
use App\Models\Round;

/**
 * Book Tap: replays the seeded book sequence and the seeded testament-per-phase order
 * (same RNG as resources/games/word-search/generator.js; keep index.js in step) and checks
 * every tap or expiry against them. The verified score is recomputed from the moves (see points()).
 */
class BookTapVerifier implements Verifier
{
    public const OT_COUNT = 39;

    public const BOOK_COUNT = 66;

    /** Seconds, used when the game has no config.time_limit. Keep in step with index.js. */
    public const DEFAULT_TIME_LIMIT = 180;

    /** Keep in step with index.js. */
    public const CORRECT_POINTS = 10;

    public const WRONG_POINTS = -10;

    public const EXPIRED_POINTS = -5;

    public const STREAK_BONUS = 2;

    public const STREAK_CAP = 10;

    public const FAST_BONUS = 3;

    public const SWITCH_BONUS = 5;

    public const FAST_MS = 1000;

    public const PHASE_MS = 30000;

    public const PHASE_COUNT = 6;

    /** Books never spawn faster than this (index.js MIN_SPAWN_MS), so book n cannot exist before n * this. */
    public const MIN_SPAWN_MS = 800;

    /** Longest a book stays up (index.js BASE_LIFE_MS). */
    public const MAX_LIFE_MS = 3000;

    /** A human cannot tap a book sooner than this after it appears. */
    public const MIN_REACTION_MS = 120;

    /** A human cannot resolve taps faster than this, on average or in a burst. */
    public const MIN_MS_PER_TAP = 150;

    public const BURST_TAPS = 5;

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
        $nativeTargets = $this->phaseTargets((string) $round->seed);

        $outcomes = [];
        $tapTimes = [];
        $seen = [];
        $awarded = [];
        $prevT = 0;
        foreach ($moves as $i => $move) {
            $label = 'Move '.($i + 1);
            if (! is_array($move)) {
                return VerificationResult::flag("{$label} is malformed.");
            }
            $t = $move['t'] ?? null;
            if (! is_int($t) || $t < $prevT || $t > $durationMs) {
                return VerificationResult::flag("{$label} has an impossible time.");
            }
            $prevT = $t;
            if ($t > $timeLimitMs + self::TIMER_SLACK_MS) {
                return VerificationResult::flag("{$label} is after the time limit.");
            }

            $n = $move['n'] ?? null;
            $p = $move['p'] ?? null;
            $s = $move['s'] ?? null;
            $k = $move['k'] ?? null;
            if (! is_int($n) || $n < 0 || ! isset($sequence[$n]) || ! is_int($p) || ! is_int($s) || ! in_array($k, ['t', 'x'], true)) {
                return VerificationResult::flag("{$label} is not a book in this round.");
            }
            if (isset($seen[$n])) {
                return VerificationResult::flag('The same book was resolved twice.');
            }
            $seen[$n] = true;
            if ($n > intdiv($s, self::MIN_SPAWN_MS)) {
                return VerificationResult::flag("{$label} uses a book before it could have appeared.");
            }
            if ($p < 0 || $p >= self::PHASE_COUNT || $s < $p * self::PHASE_MS || ($p < self::PHASE_COUNT - 1 && $s >= ($p + 1) * self::PHASE_MS)) {
                return VerificationResult::flag("{$label} has a book from the wrong phase.");
            }
            $age = $t - $s;
            if ($age < 0 || $age > self::MAX_LIFE_MS + self::TIMER_SLACK_MS) {
                return VerificationResult::flag("{$label} has an impossible book age.");
            }
            if ($k === 't' && $age < self::MIN_REACTION_MS) {
                return VerificationResult::flag("{$label} tapped a book before a person could react.");
            }

            $isTarget = ($sequence[$n] < self::OT_COUNT) === ! $nativeTargets[$p];
            if ($k === 't') {
                $tapTimes[] = $t;
                if (! $isTarget) {
                    $outcomes[] = ['k' => 'w'];

                    continue;
                }
                $q = min(self::PHASE_COUNT - 1, intdiv($t, self::PHASE_MS));
                $first = $q >= 1 && ! isset($awarded[$q]);
                $awarded[$q] = true;
                $outcomes[] = ['k' => 'c', 'fast' => $age < self::FAST_MS, 'first' => $first];
            } elseif ($isTarget) {
                $outcomes[] = ['k' => 'x'];
            }
        }

        $taps = count($tapTimes);
        if ($durationMs < $taps * self::MIN_MS_PER_TAP) {
            return VerificationResult::flag("{$taps} taps in {$durationMs}ms is implausibly fast.");
        }
        for ($i = self::BURST_TAPS - 1; $i < $taps; $i++) {
            if ($tapTimes[$i] - $tapTimes[$i - self::BURST_TAPS + 1] < self::BURST_MS) {
                return VerificationResult::flag(self::BURST_TAPS.' taps were made at almost the same instant.');
            }
        }

        $claimable = self::points($outcomes);
        if ($score > $claimable) {
            return VerificationResult::flag("Claimed {$score} points but the moves earn {$claimable}.");
        }

        return VerificationResult::verified($claimable);
    }

    /**
     * Mirrors scoreFor() in index.js. A correct tap earns 10 plus 2 per correct tap already
     * in the streak (up to 10), 3 more when fast and 5 more for the first correct tap after a
     * switch. A wrong tap costs 10 and a missed target book 5; both end the streak. Never below zero.
     *
     * @param  list<array{k: string, fast?: bool, first?: bool}>  $outcomes  k: 'c' correct, 'w' wrong, 'x' target expired
     */
    public static function points(array $outcomes): int
    {
        $points = 0;
        $streak = 0;
        foreach ($outcomes as $outcome) {
            if ($outcome['k'] === 'c') {
                $points += self::CORRECT_POINTS + self::STREAK_BONUS * min($streak, self::STREAK_CAP);
                if ($outcome['fast'] ?? false) {
                    $points += self::FAST_BONUS;
                }
                if ($outcome['first'] ?? false) {
                    $points += self::SWITCH_BONUS;
                }
                $streak++;
            } else {
                $points += $outcome['k'] === 'w' ? self::WRONG_POINTS : self::EXPIRED_POINTS;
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
        return implode(',', $this->sequence($seed, 40)).'|'.implode('', array_map(fn (bool $nt): string => $nt ? 'n' : 'o', $this->phaseTargets($seed)));
    }

    /**
     * Target testament per 30 s phase (true = New Testament). Phase 0 is always NT; phases 1-5
     * are two NT and three OT in a seeded order.
     *
     * @return list<bool>
     */
    public function phaseTargets(string $seed): array
    {
        $this->seedRng($seed.':phases');
        $rest = [true, true, false, false, false];
        for ($i = 4; $i > 0; $i--) {
            $j = $this->int($i + 1);
            [$rest[$i], $rest[$j]] = [$rest[$j], $rest[$i]];
        }

        return [true, ...$rest];
    }

    /**
     * Book indexes (0-38 Old Testament, 39-65 New Testament) in the order they spawn.
     * Every book appears once per shuffled cycle of all 66, so none repeats until the cycle is used up.
     *
     * @return list<int>
     */
    public function sequence(string $seed, int $length): array
    {
        $this->seedRng($seed.':books');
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
