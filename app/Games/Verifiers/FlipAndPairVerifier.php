<?php

namespace App\Games\Verifiers;

use App\Games\Contracts\Verifier;
use App\Games\VerificationResult;
use App\Models\Round;

/**
 * Replays a Flip and Pair round: rebuilds the deck from the round's seed, walks the recorded moves and recomputes the score.
 */
class FlipAndPairVerifier implements Verifier
{
    public const PAIR_COUNT = 12;

    /** Golden pair bonus parts. Keep in step with index.js. */
    public const GOLDEN_BASE = 100;

    public const GOLDEN_SPEED_MAX = 100;

    public const GOLDEN_SPEED_DECAY = 8;

    public const GOLDEN_STREAK_STEP = 25;

    /** Fastest believable time per matched pair. */
    public const MIN_MS_PER_MATCH = 1500;

    /** Fastest believable gap between two recorded moves. */
    public const MIN_TURN_GAP_MS = 300;

    public const MAX_MOVES = 300;

    /** Seconds, used when the game has no config.time_limit. Keep in step with index.js. */
    public const DEFAULT_TIME_LIMIT = 300;

    /** Time the tiles are shown before the clock starts. Keep in step with index.js. */
    public const PREVIEW_MS = 4000;

    public const NETWORK_ALLOWANCE_MS = 5000;

    public const TIMER_SLACK_MS = 2000;

    public const LATE_SUBMIT_GRACE_MS = 15000;

    private const MASK = 0xFFFFFFFF;

    private int $state = 0;

    /**
     * @param  array<int, mixed>|null  $moves
     */
    public function verify(Round $round, int $score, int $durationMs, ?array $moves, ?string $layoutSeed = null, ?int $elapsedMs = null): VerificationResult
    {
        $timeLimitMs = (int) ($round->game->config['time_limit'] ?? self::DEFAULT_TIME_LIMIT) * 1000;

        if ($elapsedMs !== null && $elapsedMs > $timeLimitMs + self::LATE_SUBMIT_GRACE_MS) {
            return VerificationResult::flag("Submitted {$elapsedMs}ms after start, past the time limit.");
        }

        $deck = $this->deck((string) $round->seed, $layoutSeed);

        $moves ??= [];
        if ($score > 0 && $moves === []) {
            return VerificationResult::flag('Score claimed without any moves.');
        }
        if (count($moves) > self::MAX_MOVES) {
            return VerificationResult::flag('Too many moves.');
        }

        $matched = [];
        $goldenBonus = 0;
        $golden = $this->goldenPair((string) $round->seed, $layoutSeed);
        $pairs = 0;
        $streak = 0;
        $comboBonus = 0;
        $misses = 0;
        $prevT = 0;

        foreach (array_values($moves) as $i => $move) {
            $label = 'Move '.($i + 1);
            $t = is_array($move) ? ($move['t'] ?? null) : null;
            $cards = is_array($move) ? ($move['c'] ?? null) : null;

            if (! is_int($t) || $t < $prevT || $t > $durationMs) {
                return VerificationResult::flag("{$label} has an impossible time.");
            }
            if ($t > $timeLimitMs + self::TIMER_SLACK_MS) {
                return VerificationResult::flag("{$label} is after the time limit.");
            }
            if ($i > 0 && $t - $prevT < self::MIN_TURN_GAP_MS) {
                return VerificationResult::flag("{$label} comes implausibly soon after the last one.");
            }
            $prevT = $t;

            if (! is_array($cards) || count($cards) !== 2) {
                return VerificationResult::flag("{$label} has no valid cards.");
            }
            foreach ($cards as $card) {
                if (! is_int($card) || $card < 0 || $card >= count($deck)) {
                    return VerificationResult::flag("{$label} flips a card that does not exist.");
                }
            }

            [$a, $b] = $cards;
            if ($a === $b) {
                return VerificationResult::flag("{$label} is not a valid pair attempt.");
            }
            if (isset($matched[$a]) || isset($matched[$b])) {
                return VerificationResult::flag("{$label} flips a card that is already matched.");
            }

            if ($deck[$a] === $deck[$b]) {
                $matched[$a] = $matched[$b] = true;
                $pairs++;
                $streak++;
                $comboBonus += 25 * ($streak - 1);
                if ($deck[$a] === $golden) {
                    $goldenBonus = self::goldenBonus($i + 1, $streak);
                }
            } else {
                $misses++;
                $streak = 0;
            }
        }

        if ($durationMs < $pairs * self::MIN_MS_PER_MATCH) {
            return VerificationResult::flag("{$pairs} pairs in {$durationMs}ms is implausibly fast.");
        }

        $finishMs = $moves === [] ? 0 : $prevT;
        if ($elapsedMs !== null) {
            $finishMs = max($finishMs, $elapsedMs - self::PREVIEW_MS - self::NETWORK_ALLOWANCE_MS);
        }

        $claimable = self::points($pairs, $comboBonus, $misses, $goldenBonus, $finishMs, $timeLimitMs);
        if ($score > self::points($pairs, $comboBonus, $misses, $goldenBonus, 0, $timeLimitMs)) {
            return VerificationResult::flag("Claimed {$score} points but the moves earn at most {$claimable}.");
        }

        return VerificationResult::verified($claimable);
    }

    public function puzzleKey(string $seed, ?int $puzzleId = null): string
    {
        return 'disciples';
    }

    /**
     * @return array<int, int>
     */
    public function livePuzzleIds(): array
    {
        return [];
    }

    /**
     * Card ids in board order. Mirrors buildDeck() in index.js.
     *
     * @return list<int>
     */
    public function deck(string $seed, ?string $layoutSeed = null): array
    {
        $deck = [];
        for ($id = 0; $id < self::PAIR_COUNT; $id++) {
            $deck[] = $id;
            $deck[] = $id;
        }

        $this->seedRng(($layoutSeed !== null && $layoutSeed !== '' ? $layoutSeed : $seed).':deck');
        $n = count($deck);
        for ($i = 0; $i < $n; $i++) {
            $j = $i + $this->int($n - $i);
            [$deck[$i], $deck[$j]] = [$deck[$j], $deck[$i]];
        }

        return $deck;
    }

    /**
     * The pair id worth the golden bonus. Mirrors goldenPairFor() in index.js.
     */
    public function goldenPair(string $seed, ?string $layoutSeed = null): int
    {
        $this->seedRng(($layoutSeed !== null && $layoutSeed !== '' ? $layoutSeed : $seed).':gold');

        return $this->int(self::PAIR_COUNT);
    }

    /**
     * Golden pair bonus for a match made on the given move number (1-based) with the given streak length.
     * Mirrors goldenBonusFor() in index.js.
     */
    public static function goldenBonus(int $moveNumber, int $streak): int
    {
        $speed = max(0, self::GOLDEN_SPEED_MAX - self::GOLDEN_SPEED_DECAY * ($moveNumber - 1));

        return self::GOLDEN_BASE + $speed + self::GOLDEN_STREAK_STEP * $streak;
    }

    /**
     * Mirrors breakdownFor() and scoreFor() in index.js.
     */
    public static function points(int $pairs, int $comboBonus, int $misses, int $goldenBonus, int $finishMs, int $limitMs): int
    {
        $points = $pairs * 100 + $comboBonus + $goldenBonus;

        if ($pairs === self::PAIR_COUNT) {
            $points += intdiv(max(0, $limitMs - $finishMs), 1000) * 2;
            $points += max(0, 20 - $misses) * 10;
        }

        return max(0, $points);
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
