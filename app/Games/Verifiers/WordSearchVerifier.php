<?php

namespace App\Games\Verifiers;

use App\Games\Contracts\Verifier;
use App\Games\VerificationResult;
use App\Models\Round;

/**
 * Word Search: rebuilds the round's puzzle from its seed (a PHP port of
 * resources/games/word-search/generator.js; keep both in step) and replays
 * every found word. The verified score is recomputed from the move times (see points()).
 */
class WordSearchVerifier implements Verifier
{
    /** Fastest plausible average time per found word. */
    public const MIN_MS_PER_WORD = 1500;

    /** Seconds, used when the game has no config.time_limit. Keep in step with index.js. */
    public const DEFAULT_TIME_LIMIT = 300;

    public const POINTS_PER_WORD = 50;

    public const MAX_SPEED_BONUS = 50;

    private const ORIENTATIONS = [
        [0, 1], [1, 0], [1, 1], [0, -1],
        [-1, 0], [-1, -1], [-1, 1], [1, -1],
        [-1, 0], [-1, -1], [-1, 1], [1, -1],
    ];

    private const MAX_ATTEMPTS = 10000;

    private const LAYOUT_TRIES = 20;

    private const MASK = 0xFFFFFFFF;

    private int $state = 0;

    public function verify(Round $round, int $score, int $durationMs, ?array $moves, ?string $layoutSeed = null, ?int $elapsedMs = null): VerificationResult
    {
        $puzzle = $this->generate((string) $round->seed, $layoutSeed, puzzleId: $round->puzzle_id);
        $playable = [];
        foreach ($puzzle['placed'] as $p) {
            $playable[$p['word']] = true;
        }

        $moves ??= [];
        if ($score > 0 && $moves === []) {
            return VerificationResult::flag('Score claimed without any moves.');
        }
        if (count($moves) > count($playable)) {
            return VerificationResult::flag('More moves than words in the puzzle.');
        }

        $found = [];
        $times = [];
        $prevT = 0;
        foreach ($moves as $i => $move) {
            $word = $this->checkMove($move, $puzzle['grid'], $puzzle['size']);
            if ($word === null || ! isset($playable[$word])) {
                return VerificationResult::flag('Move '.($i + 1).' is not a word in this puzzle.');
            }
            if (isset($found[$word])) {
                return VerificationResult::flag('The same word was submitted twice.');
            }
            $t = $move['t'] ?? null;
            if (! is_int($t) || $t < $prevT || $t > $durationMs) {
                return VerificationResult::flag('Move '.($i + 1).' has an impossible time.');
            }
            $found[$word] = true;
            $times[] = $prevT = $t;
        }

        $valid = count($found);
        if ($durationMs < $valid * self::MIN_MS_PER_WORD) {
            return VerificationResult::flag("{$valid} words in {$durationMs}ms is implausibly fast.");
        }

        $limitMs = (int) ($round->game->config['time_limit'] ?? self::DEFAULT_TIME_LIMIT) * 1000;
        $points = self::points($times, $valid === count($playable), $limitMs);
        if ($score > $points) {
            return VerificationResult::flag("Claimed {$score} points but the moves earn {$points}.");
        }

        return VerificationResult::verified($points);
    }

    /**
     * Speed scoring (docs/word-search/scoring-proposal.md, option A). Mirrors scoreFor() in index.js.
     * 50 per word; per word a bonus of 50 − 2 × seconds since the previous find (floored at 0);
     * if every word was found, half the seconds left when the last one was found.
     *
     * @param  list<int>  $times  ms since start of each find, non-decreasing
     */
    public static function points(array $times, bool $completed, int $limitMs): int
    {
        $points = 0;
        $prev = 0;
        foreach ($times as $t) {
            $points += self::POINTS_PER_WORD + max(0, self::MAX_SPEED_BONUS - intdiv($t - $prev, 500));
            $prev = $t;
        }
        if ($completed && $times !== []) {
            $points += intdiv(max(0, $limitMs - $prev), 2000);
        }

        return $points;
    }

    /**
     * The word spelled by a move {w, c: [r1, c1, r2, c2]}, or null if the move is malformed.
     *
     * @param  list<list<string>>  $grid
     */
    private function checkMove(mixed $move, array $grid, int $size): ?string
    {
        if (! is_array($move) || ! isset($move['c']) || ! is_array($move['c']) || count($move['c']) !== 4) {
            return null;
        }

        $c = array_values($move['c']);
        foreach ($c as $v) {
            if (! is_int($v) || $v < 0 || $v >= $size) {
                return null;
            }
        }
        [$r1, $c1, $r2, $c2] = $c;

        $dr = $r2 <=> $r1;
        $dc = $c2 <=> $c1;
        if ($r1 !== $r2 && $c1 !== $c2 && abs($r2 - $r1) !== abs($c2 - $c1)) {
            return null;
        }

        $n = max(abs($r2 - $r1), abs($c2 - $c1));
        $letters = [];
        for ($i = 0; $i <= $n; $i++) {
            $letters[] = $grid[$r1 + $dr * $i][$c1 + $dc * $i];
        }
        $word = implode('|', $letters);

        if (isset($move['w']) && $move['w'] !== $word) {
            return null;
        }

        return $word;
    }

    public function livePuzzleIds(): array
    {
        return array_column($this->pool('LIVE'), 'id');
    }

    public function puzzleKey(string $seed, ?int $puzzleId = null): string
    {
        return $this->generate($seed, puzzleId: $puzzleId)['name'];
    }

    /**
     * @return array{name: string, size: int, grid: list<list<string>>, placed: list<array{word: string, cells: array<int>}>}
     */
    public function generate(string $seed, ?string $layoutSeed = null, string $mode = 'LIVE', ?int $puzzleId = null): array
    {
        $pool = $this->pool($mode);
        $this->seedRng($seed);
        // Always draw, so the layout that follows is the same with or without a chosen puzzle.
        $puzzle = $pool[$this->int(count($pool))];
        // The round's own puzzle wins, even if it has since been moved to PRACTICE.
        if ($puzzleId !== null) {
            $puzzle = array_column($this->puzzles(), null, 'id')[$puzzleId] ?? $puzzle;
        }
        $size = (int) $puzzle['grid'];
        $words = $this->filterLengthyWords($puzzle['words'], $size);

        // The round seed picks the words and a base layout. A per-attempt layout seed re-places
        // exactly those words (trying "<seed>#k" until all fit, else keeping the base) and fills.
        $grid = array_fill(0, $size, array_fill(0, $size, ''));
        $placed = $this->placeWords($grid, $size, $words);

        if ($layoutSeed !== null && $layoutSeed !== '') {
            $target = array_column($placed, 'word');
            $baseState = $this->state;
            $found = false;
            for ($k = 0; $k < self::LAYOUT_TRIES; $k++) {
                $this->seedRng($k === 0 ? $layoutSeed : $layoutSeed.'#'.$k);
                $tryGrid = array_fill(0, $size, array_fill(0, $size, ''));
                $tryPlaced = $this->placeWords($tryGrid, $size, $target);
                if (count($tryPlaced) === count($target)) {
                    [$grid, $placed, $found] = [$tryGrid, $tryPlaced, true];
                    break;
                }
            }
            if (! $found) {
                $this->state = $baseState;
            }
        }

        $alphabet = [];
        foreach ($words as $w) {
            foreach (explode('|', $w) as $seg) {
                $alphabet[$seg] = true;
            }
        }
        $alphabet = array_map(fn ($s) => mb_strtoupper((string) $s), array_keys($alphabet));

        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c < $size; $c++) {
                if ($grid[$r][$c] === '') {
                    $grid[$r][$c] = $alphabet[$this->int(count($alphabet))];
                }
            }
        }

        return ['name' => $puzzle['name'], 'size' => $size, 'grid' => $grid, 'placed' => $placed];
    }

    /**
     * @return list<array{id: int, mode: string, name: string, grid: int, words: list<string>}>
     */
    private function puzzles(): array
    {
        return json_decode((string) file_get_contents(resource_path('games/word-search/puzzles.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Same filter as puzzlePool() in generator.js. Only Live attempts are verified.
     *
     * @return list<array{id: int, mode: string, name: string, grid: int, words: list<string>}>
     */
    private function pool(string $mode): array
    {
        return array_values(array_filter($this->puzzles(), fn (array $p): bool => $p['mode'] === $mode));
    }

    /**
     * @param  list<string>  $words
     * @return list<string>
     */
    private function filterLengthyWords(array $words, int $size): array
    {
        $out = [];
        foreach (array_unique($words) as $w) {
            $w = (string) preg_replace('/\|+$/', '', $w);
            if (count(explode('|', $w)) <= $size) {
                $out[] = $w;
            }
        }

        return $out;
    }

    /**
     * @param  list<list<string>>  $grid
     * @param  list<string>  $words
     * @return list<array{word: string, cells: array<int>}>
     */
    private function placeWords(array &$grid, int $size, array $words): array
    {
        // JS sorts by String.length (UTF-16 code units), stable, longest first.
        $sorted = $words;
        usort($sorted, fn ($a, $b) => $this->utf16Length($b) <=> $this->utf16Length($a));

        $placed = [];
        foreach ($sorted as $word) {
            $segments = explode('|', $word);
            $len = count($segments);
            $ok = false;
            for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
                $o = $this->int(12);
                $row = $this->int($size);
                $col = $this->int($size);
                if ($this->canPlace($grid, $size, $len, $row, $col, $o)) {
                    [$dr, $dc] = self::ORIENTATIONS[$o];
                    foreach ($segments as $i => $seg) {
                        $grid[$row + $dr * $i][$col + $dc * $i] = $seg;
                    }
                    $n = $len - 1;
                    $placed[] = ['word' => $word, 'cells' => [$row, $col, $row + $dr * $n, $col + $dc * $n]];
                    $ok = true;
                    break;
                }
            }
            if (! $ok) {
                break;
            }
        }

        return $placed;
    }

    /** @param  list<list<string>>  $grid */
    private function canPlace(array $grid, int $size, int $len, int $row, int $col, int $o): bool
    {
        [$dr, $dc] = self::ORIENTATIONS[$o];
        $endRow = $row + $dr * ($len - 1);
        $endCol = $col + $dc * ($len - 1);
        if ($endRow < 0 || $endRow >= $size || $endCol < 0 || $endCol >= $size) {
            return false;
        }
        for ($i = 0; $i < $len; $i++) {
            if ($grid[$row + $dr * $i][$col + $dc * $i] !== '') {
                return false;
            }
        }

        return true;
    }

    private function utf16Length(string $s): int
    {
        return intdiv(strlen(mb_convert_encoding($s, 'UTF-16LE', 'UTF-8')), 2);
    }

    // --- RNG: FNV-1a seed hash, then mulberry32 (matches createRng in generator.js) ---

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

    /** floor(u / 2^32 * n), exactly as the JS does it. */
    private function int(int $n): int
    {
        return ($this->nextU32() * $n) >> 32;
    }

    /** 32-bit multiply, low 32 bits, unsigned (Math.imul >>> 0). */
    private function imul(int $a, int $b): int
    {
        $a &= self::MASK;
        $b &= self::MASK;

        return (($a * ($b & 0xFFFF)) + ((($a * ($b >> 16)) & 0xFFFF) << 16)) & self::MASK;
    }
}
