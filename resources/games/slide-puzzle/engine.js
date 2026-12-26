// Pure game rules, no DOM. SlidePuzzleVerifier.php replicates all of this to
// check live runs, so any change here must be made there too.
import { createRng } from '../word-search/generator.js';

export const SIZES = {
    '3x3': { cols: 3, rows: 3, band: [10, 14] },
    '3x4': { cols: 3, rows: 4, band: [14, 18] },
    '4x4': { cols: 4, rows: 4, band: [20, 26] },
    '4x5': { cols: 4, rows: 5, band: [28, 36] },
    '5x5': { cols: 5, rows: 5, band: [36, 46] },
};

/** Sizes a player can pick in practice. */
export const PRACTICE_SIZES = ['3x3', '4x4', '5x5'];

/** The live board of a round with a picture: one 4x4 board. */
export const LIVE_STAGES = [{ scene: null, cols: 4, rows: 4, base: 800, bonus: 400 }];

/** The three live boards of a round from before pictures, in order. */
export const LEGACY_STAGES = [
    { scene: 'noah', cols: 3, rows: 3, base: 300, bonus: 150 },
    { scene: 'david', cols: 3, rows: 4, base: 500, bonus: 250 },
    { scene: 'storm', cols: 4, rows: 4, base: 800, bonus: 400 },
];

export const SCORING = {
    parFactor: 3,
    timeBonusPerSecond: 2,
    perHomeTile: 10,
    peekCost: 25,
    goldenBonus: 100,
    goldenMs: 30000,
};

export const MAX_MOVES = 2500;

const SCRAMBLE_CAP = 20000;

/** Sum of how far every picture tile is from home. */
export function distance(tiles, cols) {
    let total = 0;
    for (let pos = 0; pos < tiles.length; pos++) {
        const id = tiles[pos];
        if (id === tiles.length - 1) {
            continue;
        }
        total += Math.abs((pos % cols) - (id % cols)) + Math.abs(Math.floor(pos / cols) - Math.floor(id / cols));
    }

    return total;
}

/** Positions next to `pos`, always in the order up, down, left, right. */
function neighbours(pos, cols, rows) {
    const list = [];
    const col = pos % cols;
    const row = Math.floor(pos / cols);
    if (row > 0) {
        list.push(pos - cols);
    }
    if (row < rows - 1) {
        list.push(pos + cols);
    }
    if (col > 0) {
        list.push(pos - 1);
    }
    if (col < cols - 1) {
        list.push(pos + 1);
    }

    return list;
}

/**
 * Shuffle by legal moves from the solved board, so it can always be solved.
 * `walk` lists the gap's positions on the way, for tests to retrace.
 */
export function scramble(cols, rows, seed) {
    const [low, high] = SIZES[`${cols}x${rows}`].band;
    const rng = createRng(seed);
    const target = low + rng.int(high - low + 1);
    const tiles = Array.from({ length: cols * rows }, (_, i) => i);
    let gap = tiles.length - 1;
    let previous = -1;
    const walk = [gap];

    for (let step = 0; step < SCRAMBLE_CAP && distance(tiles, cols) !== target; step++) {
        const options = neighbours(gap, cols, rows).filter((pos) => pos !== previous);
        const next = options[rng.int(options.length)];
        [tiles[gap], tiles[next]] = [tiles[next], tiles[gap]];
        previous = gap;
        gap = next;
        walk.push(gap);
    }

    return { tiles, walk };
}

/**
 * Slide the strip between position `i` and the gap towards the gap.
 * Changes `tiles` and returns the number of tiles moved (0 = not a move).
 */
export function slide(tiles, cols, i) {
    let gap = tiles.indexOf(tiles.length - 1);
    if (!Number.isInteger(i) || i < 0 || i >= tiles.length || i === gap) {
        return 0;
    }

    let step;
    if (Math.floor(i / cols) === Math.floor(gap / cols)) {
        step = i > gap ? 1 : -1;
    } else if (i % cols === gap % cols) {
        step = i > gap ? cols : -cols;
    } else {
        return 0;
    }

    let moved = 0;
    while (gap !== i) {
        [tiles[gap], tiles[gap + step]] = [tiles[gap + step], tiles[gap]];
        gap += step;
        moved++;
    }

    return moved;
}

export const isSolved = (tiles) => tiles.every((id, pos) => id === pos);

export const parFor = (tiles, cols) => distance(tiles, cols) * SCORING.parFactor;

export function boardPoints(stage, moves, par) {
    return stage.base + (moves <= par ? stage.bonus : Math.floor((stage.bonus * par) / moves));
}

/** The tile that pays extra when it gets home early in the stage. */
export function goldenTile(tiles, seed) {
    const candidates = tiles
        .map((id, pos) => ({ id, pos }))
        .filter(({ id, pos }) => id !== tiles.length - 1 && id !== pos)
        .map(({ id }) => id)
        .sort((a, b) => a - b);

    return candidates.length ? candidates[createRng(seed).int(candidates.length)] : null;
}

/**
 * One live run: its boards under one clock. All times are play-clock
 * milliseconds (the clock pauses while a verse is shown).
 */
export function createRun(seed, limitMs, stages = LEGACY_STAGES) {
    const run = {
        stages,
        stage: 0,
        tiles: [],
        start: [],
        par: 0,
        golden: null,
        goldenPaid: false,
        goldenCount: 0,
        stageStart: 0,
        stageMoves: 0,
        totalMoves: 0,
        peeks: 0,
        boardScores: [],
        done: false,
    };

    function deal(stage, at) {
        const { cols, rows } = stages[stage];
        run.stage = stage;
        run.tiles = scramble(cols, rows, `${seed}:stage${stage + 1}`).tiles;
        run.start = run.tiles.slice();
        run.par = parFor(run.tiles, cols);
        run.golden = goldenTile(run.tiles, `${seed}:gold${stage + 1}`);
        run.goldenPaid = false;
        run.stageStart = at;
        run.stageMoves = 0;
    }

    /** Returns null for a move that does nothing. */
    run.move = (t, i) => {
        if (run.done) {
            return null;
        }
        const stage = stages[run.stage];
        const steps = slide(run.tiles, stage.cols, i);
        if (!steps) {
            return null;
        }

        run.stageMoves += steps;
        run.totalMoves += steps;

        let golden = false;
        if (!run.goldenPaid && run.golden !== null && run.tiles[run.golden] === run.golden && t - run.stageStart <= SCORING.goldenMs) {
            run.goldenPaid = golden = true;
            run.goldenCount++;
        }

        const solved = isSolved(run.tiles);
        if (solved) {
            run.boardScores.push(boardPoints(stage, run.stageMoves, run.par));
            run.done = run.boardScores.length === stages.length;
        }

        return { steps, golden, solved };
    };

    run.peek = () => {
        run.peeks++;
    };

    run.nextStage = (at) => deal(run.stage + 1, at);

    /** Score with the run ending at `finishMs` (which only matters if all boards are done). */
    run.score = (finishMs) => {
        const boards = run.boardScores.reduce((sum, points) => sum + points, 0);
        const timeBonus = run.done ? SCORING.timeBonusPerSecond * Math.floor(Math.max(0, limitMs - finishMs) / 1000) : 0;
        const unfinished = run.boardScores.length > run.stage ? 0 : SCORING.perHomeTile * run.tiles.filter(
            (id, pos) => id === pos && run.start[pos] !== pos && id !== run.tiles.length - 1,
        ).length;
        const golden = SCORING.goldenBonus * run.goldenCount;
        const peekPenalty = SCORING.peekCost * Math.max(0, run.peeks - 1);

        return {
            boards,
            timeBonus,
            unfinished,
            golden,
            peekPenalty,
            total: Math.max(0, boards + timeBonus + unfinished + golden - peekPenalty),
        };
    };

    deal(0, 0);

    return run;
}
