// Pure, seeded puzzle generation for Word Search.
// Mirrored in PHP by App\Games\Verifiers\WordSearchVerifier — keep both in step.

export const ORIENTATIONS = [
    [0, 1], [1, 0], [1, 1], [0, -1],
    [-1, 0], [-1, -1], [-1, 1], [1, -1],
    [-1, 0], [-1, -1], [-1, 1], [1, -1],
];

const MAX_ATTEMPTS = 10000;

/** FNV-1a hash of the seed string, then mulberry32. Returns a function giving the next raw uint32. */
export function createRng(seed) {
    let a = 0x811c9dc5;
    const s = String(seed);
    for (let i = 0; i < s.length; i++) {
        a ^= s.charCodeAt(i);
        a = Math.imul(a, 0x01000193) >>> 0;
    }

    const nextU32 = () => {
        a = (a + 0x6d2b79f5) >>> 0;
        let t = a;
        t = Math.imul(t ^ (t >>> 15), t | 1);
        t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
        return (t ^ (t >>> 14)) >>> 0;
    };

    // floor(r * n) where r = u / 2^32, computed exactly.
    return { int: (n) => Math.floor((nextU32() / 4294967296) * n) };
}

export function filterLengthyWords(words, gridSize) {
    return [...new Set(words)]
        .map((w) => w.replace(/\|+$/, ''))
        .filter((w) => w.split('|').length <= gridSize);
}

function canPlace(grid, size, len, row, col, o) {
    const [dr, dc] = ORIENTATIONS[o];
    const endRow = row + dr * (len - 1);
    const endCol = col + dc * (len - 1);
    if (endRow < 0 || endRow >= size || endCol < 0 || endCol >= size) return false;
    for (let i = 0; i < len; i++) {
        if (grid[row + dr * i][col + dc * i] !== '') return false;
    }
    return true;
}

/**
 * Places words into the grid. Stops at the first word that cannot be placed;
 * the words placed before it are the playable set.
 * Returns [{word, cells: [r1, c1, r2, c2]}] in placement order.
 */
export function placeWords(grid, size, words, rng) {
    const sorted = [...words].sort((a, b) => b.length - a.length);
    const placed = [];

    for (const word of sorted) {
        const segments = word.split('|');
        let ok = false;
        for (let attempt = 0; attempt < MAX_ATTEMPTS; attempt++) {
            const o = rng.int(12);
            const row = rng.int(size);
            const col = rng.int(size);
            if (canPlace(grid, size, segments.length, row, col, o)) {
                const [dr, dc] = ORIENTATIONS[o];
                segments.forEach((seg, i) => {
                    grid[row + dr * i][col + dc * i] = seg;
                });
                const n = segments.length - 1;
                placed.push({ word, cells: [row, col, row + dr * n, col + dc * n] });
                ok = true;
                break;
            }
        }
        if (!ok) break;
    }

    return placed;
}

const LAYOUT_TRIES = 20;

const emptyGrid = (size) => Array.from({ length: size }, () => Array(size).fill(''));

/**
 * The puzzles one kind of play may use, by each entry's "mode" in puzzles.json: Live attempts
 * get "LIVE", everything else "PRACTICE". The two never mix.
 */
export function puzzlePool(puzzles, playMode) {
    const wanted = playMode === 'ranked' ? 'LIVE' : 'PRACTICE';

    return puzzles.filter((p) => p.mode === wanted);
}

/**
 * Builds the full puzzle. The round seed picks the puzzle and its base layout, so every
 * player in a round gets the same words. The layout seed, if given, re-places those same
 * words and fills the grid, so each attempt gets its own letter positions; derived seeds
 * ("<layoutSeed>#k") are tried until one fits every word, else the base layout is kept.
 * Without a layout seed one RNG stream does pick, place, fill in that order.
 * `chosen` is the round's own puzzle (Live play); without it the seed picks one.
 * Mirrored in app/Games/Verifiers/WordSearchVerifier.php.
 */
export function generate(puzzles, seed, layoutSeed, chosen) {
    const rng = createRng(seed);
    // Always draw, so the layout that follows is the same with or without a chosen puzzle.
    const drawn = puzzles[rng.int(puzzles.length)];
    const puzzle = chosen ?? drawn;
    const size = puzzle.grid;
    const words = filterLengthyWords(puzzle.words, size);

    let grid = emptyGrid(size);
    let placed = placeWords(grid, size, words, rng);
    let fillRng = rng;

    if (layoutSeed != null && layoutSeed !== '') {
        const target = placed.map((p) => p.word);
        for (let k = 0; k < LAYOUT_TRIES; k++) {
            const tryRng = createRng(k === 0 ? layoutSeed : `${layoutSeed}#${k}`);
            const tryGrid = emptyGrid(size);
            const tryPlaced = placeWords(tryGrid, size, target, tryRng);
            if (tryPlaced.length === target.length) {
                [grid, placed, fillRng] = [tryGrid, tryPlaced, tryRng];
                break;
            }
        }
    }

    const alphabet = [...new Set(words.flatMap((w) => w.split('|')))].map((s) => s.toUpperCase());
    for (let r = 0; r < size; r++) {
        for (let c = 0; c < size; c++) {
            if (grid[r][c] === '') grid[r][c] = alphabet[fillRng.int(alphabet.length)];
        }
    }

    return { name: puzzle.name, category: puzzle.category, size, grid, placed, originalWords: puzzle.words };
}

/** Cells (as [r, c]) on the straight line between two cells, or null if not a straight line. */
export function lineCells(r1, c1, r2, c2) {
    const dr = Math.sign(r2 - r1);
    const dc = Math.sign(c2 - c1);
    const n = Math.max(Math.abs(r2 - r1), Math.abs(c2 - c1));
    if (r1 !== r2 && c1 !== c2 && Math.abs(r2 - r1) !== Math.abs(c2 - c1)) return null;
    return Array.from({ length: n + 1 }, (_, i) => [r1 + dr * i, c1 + dc * i]);
}
