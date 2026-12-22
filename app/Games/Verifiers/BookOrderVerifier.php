<?php

namespace App\Games\Verifiers;

use App\Games\Contracts\Verifier;
use App\Games\VerificationResult;
use App\Models\Round;

/**
 * Book Order: replays the seeded sets of four books (same RNG as resources/games/word-search/generator.js;
 * keep questionSets() in index.js in step). The client sends one move per question, in order, as
 * ['q' => index, 'order' => list of book indexes top to bottom|null, 't' => ms spent on it].
 * The verified score is recomputed from the moves (see points()).
 */
class BookOrderVerifier implements Verifier
{
    public const BOOK_COUNT = 66;

    public const QUESTION_COUNT = 10;

    public const BOOKS_PER_QUESTION = 4;

    /** Keep in step with index.js. */
    public const CORRECT_POINTS = 50;

    /** Seconds per question, used when the game has no config.time_limit. */
    public const DEFAULT_TIME_LIMIT = 30;

    /** The longest a wrong-answer reveal stays up (index.js REVEAL_MS). */
    public const REVEAL_MS = 8000;

    /** Nobody reads four books and orders them faster than this. */
    public const MIN_MS_PER_QUESTION = 500;

    /** Allowed past a question's own time limit (client timer drift, rendering). */
    public const QUESTION_SLACK_MS = 2000;

    public const LATE_SUBMIT_GRACE_MS = 15000;

    private const MASK = 0xFFFFFFFF;

    private int $state = 0;

    public function verify(Round $round, int $score, int $durationMs, ?array $moves, ?string $layoutSeed = null, ?int $elapsedMs = null): VerificationResult
    {
        $limitMs = (int) ($round->game->config['time_limit'] ?? self::DEFAULT_TIME_LIMIT) * 1000;

        $moves ??= [];
        if (count($moves) !== self::QUESTION_COUNT || ! array_is_list($moves)) {
            return VerificationResult::flag('Expected one answer per question.');
        }

        $allowedMs = self::QUESTION_COUNT * ($limitMs + self::REVEAL_MS);
        if ($elapsedMs !== null && $elapsedMs > $allowedMs + self::LATE_SUBMIT_GRACE_MS) {
            return VerificationResult::flag("Submitted {$elapsedMs}ms after start, past the time allowed.");
        }

        $sets = $this->questionSets((string) $round->seed);
        $points = 0;
        $spentMs = 0;
        foreach ($moves as $i => $move) {
            $label = 'Question '.($i + 1);
            $t = is_array($move) ? ($move['t'] ?? null) : null;
            if (! is_array($move) || ($move['q'] ?? null) !== $i || ! is_int($t) || $t < 0) {
                return VerificationResult::flag("{$label} has a malformed answer.");
            }
            if ($t > $limitMs + self::QUESTION_SLACK_MS) {
                return VerificationResult::flag("{$label} took longer than its time limit.");
            }

            $order = $move['order'] ?? null;
            if ($order !== null) {
                if ($t < self::MIN_MS_PER_QUESTION) {
                    return VerificationResult::flag("{$label} was answered in {$t}ms.");
                }
                if (! $this->isPermutationOf($order, $sets[$i])) {
                    return VerificationResult::flag("{$label} is not an order of this question's books.");
                }
            }
            $spentMs += $t;
            $points += self::points($sets[$i], $order, $t, $limitMs);
        }

        if ($spentMs > $durationMs) {
            return VerificationResult::flag('Question times add up to more than the round took.');
        }
        if ($score > $points) {
            return VerificationResult::flag("Claimed {$score} points but the answers earn {$points}.");
        }

        return VerificationResult::verified($points);
    }

    /**
     * Mirrors pointsFor() in index.js: 50 plus one per whole second left when the order is
     * ascending (Bible order), otherwise nothing.
     *
     * @param  list<int>  $set
     * @param  list<int>|null  $order
     */
    public static function points(array $set, ?array $order, int $t, int $limitMs): int
    {
        if ($order === null) {
            return 0;
        }
        $want = $set;
        sort($want);
        if ($order !== $want) {
            return 0;
        }

        return self::CORRECT_POINTS + max(0, intdiv($limitMs - $t, 1000));
    }

    /** @return list<int> */
    public function livePuzzleIds(): array
    {
        return [];
    }

    public function puzzleKey(string $seed, ?int $puzzleId = null): string
    {
        return implode('|', array_map(fn (array $set): string => implode(',', $set), $this->questionSets($seed)));
    }

    /**
     * Four distinct book indexes (0-38 Old Testament, 39-65 New Testament) per question, as shown
     * top to bottom. A set that happens to be in order already has its first two books swapped.
     *
     * @return list<list<int>>
     */
    public function questionSets(string $seed): array
    {
        $this->seedRng($seed.':sets');
        $sets = [];
        for ($q = 0; $q < self::QUESTION_COUNT; $q++) {
            $pool = range(0, self::BOOK_COUNT - 1);
            for ($i = 0; $i < self::BOOKS_PER_QUESTION; $i++) {
                $j = $i + $this->int(self::BOOK_COUNT - $i);
                [$pool[$i], $pool[$j]] = [$pool[$j], $pool[$i]];
            }
            $set = array_slice($pool, 0, self::BOOKS_PER_QUESTION);
            $ascending = true;
            for ($i = 1; $i < self::BOOKS_PER_QUESTION; $i++) {
                if ($set[$i - 1] >= $set[$i]) {
                    $ascending = false;
                }
            }
            if ($ascending) {
                [$set[0], $set[1]] = [$set[1], $set[0]];
            }
            $sets[] = $set;
        }

        return $sets;
    }

    /** @param  list<int>  $set */
    private function isPermutationOf(mixed $order, array $set): bool
    {
        if (! is_array($order) || ! array_is_list($order) || count($order) !== count($set)) {
            return false;
        }
        foreach ($order as $book) {
            if (! is_int($book)) {
                return false;
            }
        }
        $a = $order;
        $b = $set;
        sort($a);
        sort($b);

        return $a === $b;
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
