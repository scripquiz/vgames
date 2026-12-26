<?php

namespace App\Games\Verifiers;

use App\Games\Contracts\Verifier;
use App\Games\VerificationResult;
use App\Models\Round;
use App\Models\SlidePicture;

/**
 * Replays a Bible Slide run: rebuilds the boards from the round's seed, applies the recorded
 * moves and recomputes the score. Mirrors engine.js, so change both together.
 *
 * A round with a picture (puzzle_id) is one 4x4 board. Older rounds without one
 * were three boards and still replay that way.
 *
 * A solver bot that plays at human speed cannot be told apart from a person.
 */
class SlidePuzzleVerifier implements Verifier
{
    /**
     * The live board of a round with a picture.
     */
    public const SINGLE_STAGE = [
        ['cols' => 4, 'rows' => 4, 'base' => 800, 'bonus' => 400],
    ];

    /**
     * The three live boards of a round from before pictures, in order.
     */
    public const STAGES = [
        ['cols' => 3, 'rows' => 3, 'base' => 300, 'bonus' => 150],
        ['cols' => 3, 'rows' => 4, 'base' => 500, 'bonus' => 250],
        ['cols' => 4, 'rows' => 4, 'base' => 800, 'bonus' => 400],
    ];

    /** How mixed up each board size starts, as the sum of tile distances from home. */
    public const BANDS = [
        '3x3' => [10, 14],
        '3x4' => [14, 18],
        '4x4' => [20, 26],
        '5x5' => [36, 46],
    ];

    public const PAR_FACTOR = 3;

    public const TIME_BONUS_PER_SECOND = 2;

    public const PER_HOME_TILE = 10;

    public const PEEK_COST = 25;

    public const GOLDEN_BONUS = 100;

    public const GOLDEN_MS = 30000;

    public const MAX_MOVES = 2500;

    private const SCRAMBLE_CAP = 20000;

    /** Fastest believable gap between two slides (the page itself allows 60ms). */
    public const MIN_SLIDE_GAP_MS = 50;

    /** Fastest believable average over a board, once it has enough slides to judge. */
    public const MIN_MS_PER_SLIDE = 150;

    public const SPEED_CHECK_MIN_SLIDES = 10;

    /** Seconds, used when the game has no config.time_limit. Keep in step with index.js. */
    public const DEFAULT_TIME_LIMIT = 300;

    /** Longest the clock can be paused: two verse reveals. Keep in step with index.js. */
    public const MAX_PAUSE_MS = 22400;

    public const NETWORK_ALLOWANCE_MS = 5000;

    public const TIMER_SLACK_MS = 2000;

    public const LATE_SUBMIT_GRACE_MS = 15000;

    private const MASK = 0xFFFFFFFF;

    private int $state = 0;

    /**
     * @param  array<int, mixed>|null  $moves  Slides as {t, i}; a peek is {t, i: -1}.
     */
    public function verify(Round $round, int $score, int $durationMs, ?array $moves, ?string $layoutSeed = null, ?int $elapsedMs = null): VerificationResult
    {
        $timeLimitMs = (int) ($round->game->config['time_limit'] ?? self::DEFAULT_TIME_LIMIT) * 1000;

        if ($elapsedMs !== null && $elapsedMs > $timeLimitMs + self::MAX_PAUSE_MS + self::LATE_SUBMIT_GRACE_MS) {
            return VerificationResult::flag("Submitted {$elapsedMs}ms after start, past the time limit.");
        }

        $moves ??= [];
        if ($score > 0 && $moves === []) {
            return VerificationResult::flag('Score claimed without any moves.');
        }
        if (count($moves) > self::MAX_MOVES) {
            return VerificationResult::flag('Too many moves.');
        }

        $stages = self::stagesFor($round);
        $seed = (string) $round->seed;
        $stage = 0;
        $board = $this->deal($seed, $stage, $stages);
        $boards = 0;
        $goldenCount = 0;
        $peeks = 0;
        $solvedAll = false;
        $prevT = 0;
        $lastSlideAt = null;

        foreach (array_values($moves) as $n => $move) {
            $label = 'Move '.($n + 1);
            $t = is_array($move) ? ($move['t'] ?? null) : null;
            $i = is_array($move) ? ($move['i'] ?? null) : null;

            if (! is_int($t) || $t < $prevT || $t > $durationMs) {
                return VerificationResult::flag("{$label} has an impossible time.");
            }
            if ($t > $timeLimitMs + self::TIMER_SLACK_MS) {
                return VerificationResult::flag("{$label} is after the time limit.");
            }
            if ($solvedAll) {
                return VerificationResult::flag("{$label} comes after the last picture was solved.");
            }
            $prevT = $t;

            if ($i === -1) {
                $peeks++;

                continue;
            }

            if ($lastSlideAt !== null && $t - $lastSlideAt < self::MIN_SLIDE_GAP_MS) {
                return VerificationResult::flag("{$label} comes implausibly soon after the last one.");
            }
            $lastSlideAt = $t;

            $cols = $stages[$stage]['cols'];
            $steps = is_int($i) ? $this->slide($board['tiles'], $cols, $i) : 0;
            if ($steps === 0) {
                return VerificationResult::flag("{$label} is not a legal slide.");
            }
            $board['moves'] += $steps;
            $board['slides']++;

            $golden = $board['golden'];
            if (! $board['goldenPaid'] && $golden !== null && $board['tiles'][$golden] === $golden && $t - $board['startedAt'] <= self::GOLDEN_MS) {
                $board['goldenPaid'] = true;
                $goldenCount++;
            }

            if (! $this->isSolved($board['tiles'])) {
                continue;
            }

            $took = $t - $board['startedAt'];
            if ($board['slides'] >= self::SPEED_CHECK_MIN_SLIDES && $took < $board['slides'] * self::MIN_MS_PER_SLIDE) {
                return VerificationResult::flag("Picture solved with {$board['slides']} slides in {$took}ms, implausibly fast.");
            }

            $boards += self::boardPoints($stages[$stage], $board['moves'], $board['par']);

            if ($stage === count($stages) - 1) {
                $solvedAll = true;

                continue;
            }

            $board = $this->deal($seed, ++$stage, $stages, $t);
            $lastSlideAt = null;
        }

        $base = $boards + self::GOLDEN_BONUS * $goldenCount - self::PEEK_COST * max(0, $peeks - 1);

        if (! $solvedAll) {
            $base += self::PER_HOME_TILE * $this->broughtHome($board['tiles'], $board['start']);
        }

        $finishMs = $prevT;
        if ($elapsedMs !== null) {
            $finishMs = max($finishMs, $elapsedMs - self::MAX_PAUSE_MS - self::NETWORK_ALLOWANCE_MS);
        }

        $bonusAt = fn (int $at): int => $solvedAll ? self::TIME_BONUS_PER_SECOND * intdiv(max(0, $timeLimitMs - $at), 1000) : 0;
        $claimable = max(0, $base + $bonusAt($finishMs));

        if ($score > max(0, $base + $bonusAt($prevT))) {
            return VerificationResult::flag("Claimed {$score} points but the moves earn at most {$claimable}.");
        }

        return VerificationResult::verified($claimable);
    }

    public function puzzleKey(string $seed, ?int $puzzleId = null): string
    {
        return $seed;
    }

    /**
     * The active pictures, so each round gets one and none repeats until all are used.
     *
     * @return list<int>
     */
    public function livePuzzleIds(): array
    {
        return SlidePicture::activeIds();
    }

    /**
     * The boards a round is played on: one 4x4 when it has a picture, else the old three.
     *
     * @return list<array{cols: int, rows: int, base: int, bonus: int}>
     */
    public static function stagesFor(Round $round): array
    {
        return $round->puzzle_id === null ? self::STAGES : self::SINGLE_STAGE;
    }

    /**
     * The starting tiles of a live board and the gap's path while shuffling.
     * Mirrors scramble() in engine.js.
     *
     * @param  list<array{cols: int, rows: int, base: int, bonus: int}>|null  $stages  defaults to the old three boards
     * @return array{tiles: list<int>, walk: list<int>}
     */
    public function board(string $seed, int $stage, ?array $stages = null): array
    {
        ['cols' => $cols, 'rows' => $rows] = ($stages ?? self::STAGES)[$stage];
        [$low, $high] = self::BANDS["{$cols}x{$rows}"];

        $this->seedRng($seed.':stage'.($stage + 1));
        $target = $low + $this->int($high - $low + 1);
        $tiles = range(0, $cols * $rows - 1);
        $gap = $cols * $rows - 1;
        $previous = -1;
        $walk = [$gap];

        for ($step = 0; $step < self::SCRAMBLE_CAP && $this->distance($tiles, $cols) !== $target; $step++) {
            $options = array_values(array_filter(
                $this->neighbours($gap, $cols, $rows),
                fn (int $pos): bool => $pos !== $previous,
            ));
            $next = $options[$this->int(count($options))];
            [$tiles[$gap], $tiles[$next]] = [$tiles[$next], $tiles[$gap]];
            $previous = $gap;
            $gap = $next;
            $walk[] = $gap;
        }

        return ['tiles' => $tiles, 'walk' => $walk];
    }

    /**
     * The tile that pays extra when it gets home early. Mirrors goldenTile() in engine.js.
     *
     * @param  list<int>  $tiles
     */
    public function goldenTile(array $tiles, string $seed): ?int
    {
        $candidates = [];
        foreach ($tiles as $pos => $id) {
            if ($id !== count($tiles) - 1 && $id !== $pos) {
                $candidates[] = $id;
            }
        }
        if ($candidates === []) {
            return null;
        }
        sort($candidates);
        $this->seedRng($seed);

        return $candidates[$this->int(count($candidates))];
    }

    public static function par(int $distance): int
    {
        return $distance * self::PAR_FACTOR;
    }

    /**
     * @param  array{base: int, bonus: int}  $stage
     */
    public static function boardPoints(array $stage, int $moves, int $par): int
    {
        return $stage['base'] + ($moves <= $par ? $stage['bonus'] : intdiv($stage['bonus'] * $par, $moves));
    }

    /**
     * @param  list<array{cols: int, rows: int, base: int, bonus: int}>  $stages
     * @return array{tiles: list<int>, start: list<int>, par: int, golden: ?int, goldenPaid: bool, moves: int, slides: int, startedAt: int}
     */
    private function deal(string $seed, int $stage, array $stages, int $startedAt = 0): array
    {
        $tiles = $this->board($seed, $stage, $stages)['tiles'];

        return [
            'tiles' => $tiles,
            'start' => $tiles,
            'par' => self::par($this->distance($tiles, $stages[$stage]['cols'])),
            'golden' => $this->goldenTile($tiles, $seed.':gold'.($stage + 1)),
            'goldenPaid' => false,
            'moves' => 0,
            'slides' => 0,
            'startedAt' => $startedAt,
        ];
    }

    /**
     * Picture tiles now home that did not start there.
     *
     * @param  list<int>  $tiles
     * @param  list<int>  $start
     */
    private function broughtHome(array $tiles, array $start): int
    {
        $count = 0;
        foreach ($tiles as $pos => $id) {
            if ($id === $pos && $start[$pos] !== $pos && $id !== count($tiles) - 1) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * @param  list<int>  $tiles
     */
    private function distance(array $tiles, int $cols): int
    {
        $total = 0;
        foreach ($tiles as $pos => $id) {
            if ($id === count($tiles) - 1) {
                continue;
            }
            $total += abs($pos % $cols - $id % $cols) + abs(intdiv($pos, $cols) - intdiv($id, $cols));
        }

        return $total;
    }

    /**
     * @return list<int>
     */
    private function neighbours(int $pos, int $cols, int $rows): array
    {
        $list = [];
        $col = $pos % $cols;
        $row = intdiv($pos, $cols);
        if ($row > 0) {
            $list[] = $pos - $cols;
        }
        if ($row < $rows - 1) {
            $list[] = $pos + $cols;
        }
        if ($col > 0) {
            $list[] = $pos - 1;
        }
        if ($col < $cols - 1) {
            $list[] = $pos + 1;
        }

        return $list;
    }

    /**
     * Slides the strip between position $i and the gap. Returns the number of tiles moved, 0 if illegal.
     *
     * @param  list<int>  $tiles
     */
    private function slide(array &$tiles, int $cols, int $i): int
    {
        $gap = (int) array_search(count($tiles) - 1, $tiles, true);
        if ($i < 0 || $i >= count($tiles) || $i === $gap) {
            return 0;
        }

        if (intdiv($i, $cols) === intdiv($gap, $cols)) {
            $step = $i > $gap ? 1 : -1;
        } elseif ($i % $cols === $gap % $cols) {
            $step = $i > $gap ? $cols : -$cols;
        } else {
            return 0;
        }

        $moved = 0;
        while ($gap !== $i) {
            [$tiles[$gap], $tiles[$gap + $step]] = [$tiles[$gap + $step], $tiles[$gap]];
            $gap += $step;
            $moved++;
        }

        return $moved;
    }

    /**
     * @param  list<int>  $tiles
     */
    private function isSolved(array $tiles): bool
    {
        foreach ($tiles as $pos => $id) {
            if ($id !== $pos) {
                return false;
            }
        }

        return true;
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
