<?php

namespace App\Games\Verifiers;

use App\Games\Contracts\Verifier;
use App\Games\VerificationResult;
use App\Models\Round;

/**
 * Name Search: rebuilds the round's grid from its seed (a PHP port of
 * resources/games/name-search/generator.js; keep both in step) and replays every
 * found name and hint. The verified score is recomputed from the moves (see points()),
 * with the time bonus held to the server's clock.
 */
class NameSearchVerifier implements Verifier
{
    public const SIZE = 9;

    public const SPECIALS = ['JESUS', 'CHRIST'];

    /** Names found before hints may reveal JESUS or CHRIST. Keep in step with index.js. */
    public const SPECIAL_HINT_UNLOCK = 10;

    /** Fastest plausible average time per found name. */
    public const MIN_MS_PER_WORD = 1500;

    public const MAX_MOVES = 200;

    /** Seconds, used when the game has no config.time_limit. Keep in step with index.js. */
    public const DEFAULT_TIME_LIMIT = 300;

    /** Keep in step with index.js. */
    public const SPECIAL_POINTS = 100;

    /** Keep in step with index.js. */
    public const HINT_COST = 50;

    /** Time between start and submit that is put down to the network, not to play. */
    public const NETWORK_ALLOWANCE_MS = 5000;

    /** The browser checks its clock a few times a second, so a last move can land just past the limit. */
    public const TIMER_SLACK_MS = 2000;

    /** How long after the limit a submission may still arrive. */
    public const LATE_SUBMIT_GRACE_MS = 15000;

    /** This many names found within BURST_MS of each other is not humanly possible. */
    public const BURST_FINDS = 3;

    public const BURST_MS = 1000;

    /** Ordinary names per length; JESUS and CHRIST fill the third 5- and 6-letter slots (12 names in all). */
    private const QUOTA = [[3, 3], [4, 3], [5, 2], [6, 2]];

    private const DIRECTIONS = [
        [0, 1], [1, 0], [1, 1], [0, -1],
        [-1, 0], [-1, -1], [-1, 1], [1, -1],
    ];

    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    private const MAX_ATTEMPTS = 10000;

    private const PLACE_TRIES = 20;

    private const LAYOUT_TRIES = 20;

    private const MASK = 0xFFFFFFFF;

    private int $state = 0;

    public function verify(Round $round, int $score, int $durationMs, ?array $moves, ?string $layoutSeed = null, ?int $elapsedMs = null): VerificationResult
    {
        $timeLimitMs = (int) ($round->game->config['time_limit'] ?? self::DEFAULT_TIME_LIMIT) * 1000;
        if ($elapsedMs !== null && $elapsedMs > $timeLimitMs + self::LATE_SUBMIT_GRACE_MS) {
            return VerificationResult::flag("Submitted {$elapsedMs}ms after start, past the time limit.");
        }

        $puzzle = $this->generate((string) $round->seed, $layoutSeed);
        $playable = [];
        foreach ($puzzle['placed'] as $p) {
            $playable[$p['word']] = true;
        }

        $moves ??= [];
        if ($score > 0 && $moves === []) {
            return VerificationResult::flag('Score claimed without any moves.');
        }
        if (count($moves) > self::MAX_MOVES) {
            return VerificationResult::flag('Too many moves.');
        }

        $found = [];
        $finds = [];
        $hints = [];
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

            if (is_array($move) && array_key_exists('h', $move)) {
                $word = $move['h'];
                if (! is_string($word) || ! isset($playable[$word]) || isset($found[$word])) {
                    return VerificationResult::flag("{$label} hints a name that is not hidden.");
                }
                if (in_array($word, self::SPECIALS, true) && count($found) < self::SPECIAL_HINT_UNLOCK) {
                    return VerificationResult::flag("{$label} hints a special name before it unlocks.");
                }
                $hints[$word] = true;

                continue;
            }

            $word = $this->checkMove($move, $puzzle['grid']);
            if ($word === null || ! isset($playable[$word])) {
                return VerificationResult::flag("{$label} is not a name in this puzzle.");
            }
            if (isset($found[$word])) {
                return VerificationResult::flag('The same name was submitted twice.');
            }
            $found[$word] = true;
            $finds[] = [$word, $t];
        }

        $valid = count($found);
        if ($durationMs < $valid * self::MIN_MS_PER_WORD) {
            return VerificationResult::flag("{$valid} names in {$durationMs}ms is implausibly fast.");
        }

        for ($i = self::BURST_FINDS - 1; $i < $valid; $i++) {
            if ($finds[$i][1] - $finds[$i - self::BURST_FINDS + 1][1] < self::BURST_MS) {
                return VerificationResult::flag(self::BURST_FINDS.' names were found at almost the same instant.');
            }
        }

        $completed = $valid === count($playable);
        $claimable = self::points($finds, count($hints), $completed, $timeLimitMs);
        if ($score > $claimable) {
            return VerificationResult::flag("Claimed {$score} points but the moves earn {$claimable}.");
        }

        // A slow network must not look like cheating, so only the awarded score uses the server's clock.
        $finishMs = $finds === [] ? 0 : $finds[$valid - 1][1];
        if ($elapsedMs !== null) {
            $finishMs = max($finishMs, $elapsedMs - self::NETWORK_ALLOWANCE_MS);
        }

        return VerificationResult::verified(self::points($finds, count($hints), $completed, $timeLimitMs, $finishMs));
    }

    /**
     * Mirrors scoreFor() in index.js (see docs/name-search/README.md).
     * 10 per letter, but JESUS and CHRIST are 100 each. Finding every name adds 1 per whole
     * second left. The first distinct hint is free, each further one costs 50. Never below zero.
     *
     * @param  list<array{0: string, 1: int}>  $finds  [name, ms since start] in order
     * @param  int|null  $finishMs  when the last name was found, if not the last find's own time
     */
    public static function points(array $finds, int $distinctHints, bool $completed, int $timeLimitMs = self::DEFAULT_TIME_LIMIT * 1000, ?int $finishMs = null): int
    {
        $points = 0;
        $last = 0;
        foreach ($finds as [$word, $t]) {
            $points += in_array($word, self::SPECIALS, true) ? self::SPECIAL_POINTS : strlen($word) * 10;
            $last = $t;
        }
        if ($completed && $finds !== []) {
            $points += max(0, intdiv($timeLimitMs - ($finishMs ?? $last), 1000));
        }
        $points -= max(0, $distinctHints - 1) * self::HINT_COST;

        return max(0, $points);
    }

    /**
     * The name spelled by a move {w, c: [r1, c1, r2, c2]}, or null if the move is malformed.
     *
     * @param  list<list<string>>  $grid
     */
    private function checkMove(mixed $move, array $grid): ?string
    {
        if (! is_array($move) || ! isset($move['c']) || ! is_array($move['c']) || count($move['c']) !== 4) {
            return null;
        }

        $c = array_values($move['c']);
        foreach ($c as $v) {
            if (! is_int($v) || $v < 0 || $v >= self::SIZE) {
                return null;
            }
        }
        [$r1, $c1, $r2, $c2] = $c;
        if ($r1 !== $r2 && $c1 !== $c2 && abs($r2 - $r1) !== abs($c2 - $c1)) {
            return null;
        }

        $dr = $r2 <=> $r1;
        $dc = $c2 <=> $c1;
        $n = max(abs($r2 - $r1), abs($c2 - $c1));
        $word = '';
        for ($i = 0; $i <= $n; $i++) {
            $word .= $grid[$r1 + $dr * $i][$c1 + $dc * $i];
        }

        if (isset($move['w']) && $move['w'] !== $word) {
            return null;
        }

        return $word;
    }

    public function livePuzzleIds(): array
    {
        return [];
    }

    public function puzzleKey(string $seed, ?int $puzzleId = null): string
    {
        $words = array_column($this->generate($seed)['placed'], 'word');
        sort($words);

        return implode(',', $words);
    }

    /**
     * @return array{size: int, grid: list<list<string>>, placed: list<array{word: string, cells: array<int>}>}
     */
    public function generate(string $seed, ?string $layoutSeed = null): array
    {
        $names = json_decode((string) file_get_contents(resource_path('games/name-search/names.json')), true, flags: JSON_THROW_ON_ERROR);

        $this->seedRng($seed);
        $words = self::SPECIALS;
        foreach (self::QUOTA as [$len, $count]) {
            $pool = $names[(string) $len];
            for ($i = 0; $i < $count; $i++) {
                $j = $i + $this->int(count($pool) - $i);
                [$pool[$i], $pool[$j]] = [$pool[$j], $pool[$i]];
                $words[] = $pool[$i];
            }
        }

        ['grid' => $grid, 'placed' => $placed] = $this->layOut($words, $seed.':place', self::PLACE_TRIES);

        if ($layoutSeed !== null && $layoutSeed !== '') {
            $target = array_column($placed, 'word');
            $alt = $this->layOut($target, $layoutSeed, self::LAYOUT_TRIES);
            if (count($alt['placed']) === count($target)) {
                ['grid' => $grid, 'placed' => $placed] = $alt;
            }
        }

        $this->seedRng((($layoutSeed ?? '') !== '' ? $layoutSeed : $seed).':fill');
        for ($r = 0; $r < self::SIZE; $r++) {
            for ($c = 0; $c < self::SIZE; $c++) {
                if ($grid[$r][$c] === '') {
                    $grid[$r][$c] = self::ALPHABET[$this->int(strlen(self::ALPHABET))];
                }
            }
        }

        return ['size' => self::SIZE, 'grid' => $grid, 'placed' => $placed];
    }

    /**
     * @param  list<string>  $words
     * @return array{grid: list<list<string>>, placed: list<array{word: string, cells: array<int>}>}
     */
    private function layOut(array $words, string $seed, int $tries): array
    {
        $best = null;
        for ($k = 0; $k < $tries; $k++) {
            $this->seedRng($k === 0 ? $seed : $seed.'#'.$k);
            $grid = array_fill(0, self::SIZE, array_fill(0, self::SIZE, ''));
            $placed = $this->placeWords($grid, $words);
            if ($best === null || count($placed) > count($best['placed'])) {
                $best = ['grid' => $grid, 'placed' => $placed];
            }
            if (count($placed) === count($words)) {
                break;
            }
        }

        return $best;
    }

    /**
     * @param  list<list<string>>  $grid
     * @param  list<string>  $words
     * @return list<array{word: string, cells: array<int>}>
     */
    private function placeWords(array &$grid, array $words): array
    {
        $sorted = $words;
        usort($sorted, fn ($a, $b) => strlen($b) <=> strlen($a)); // stable, like Array.prototype.sort

        $placed = [];
        foreach ($sorted as $word) {
            $n = strlen($word) - 1;
            for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
                [$dr, $dc] = self::DIRECTIONS[$this->int(8)];
                $row = $this->int(self::SIZE);
                $col = $this->int(self::SIZE);
                if ($this->canPlace($grid, $word, $row, $col, $dr, $dc)) {
                    for ($i = 0; $i <= $n; $i++) {
                        $grid[$row + $dr * $i][$col + $dc * $i] = $word[$i];
                    }
                    $placed[] = ['word' => $word, 'cells' => [$row, $col, $row + $dr * $n, $col + $dc * $n]];
                    break;
                }
            }
        }

        return $placed;
    }

    /** @param  list<list<string>>  $grid */
    private function canPlace(array $grid, string $word, int $row, int $col, int $dr, int $dc): bool
    {
        $n = strlen($word) - 1;
        $endRow = $row + $dr * $n;
        $endCol = $col + $dc * $n;
        if ($endRow < 0 || $endRow >= self::SIZE || $endCol < 0 || $endCol >= self::SIZE) {
            return false;
        }
        $fresh = 0;
        for ($i = 0; $i <= $n; $i++) {
            $cell = $grid[$row + $dr * $i][$col + $dc * $i];
            if ($cell === '') {
                $fresh++;
            } elseif ($cell !== $word[$i]) {
                return false;
            }
        }

        return $fresh > 0;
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
