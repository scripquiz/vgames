// Pure, seeded puzzle generation for Bible Name Search.
// Mirrored in PHP by App\Games\Verifiers\NameSearchVerifier — keep both in step.

import { createRng } from '../word-search/generator.js';

export { lineCells } from '../word-search/generator.js';

export const SIZE = 9;
export const SPECIALS = ['JESUS', 'CHRIST'];

/** Ordinary names per length; JESUS and CHRIST fill the third 5- and 6-letter slots (12 names in all). */
export const QUOTA = [[3, 3], [4, 3], [5, 2], [6, 2]];

export const DIRECTIONS = [
    [0, 1], [1, 0], [1, 1], [0, -1],
    [-1, 0], [-1, -1], [-1, 1], [1, -1],
];

const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
const MAX_ATTEMPTS = 10000;
const PLACE_TRIES = 20;
const LAYOUT_TRIES = 20;

/** The specials, then a partial Fisher–Yates pick of each length's quota. */
function pickWords(names, rng) {
    const words = [...SPECIALS];
    for (const [len, count] of QUOTA) {
        const pool = [...names[String(len)]];
        for (let i = 0; i < count; i++) {
            const j = i + rng.int(pool.length - i);
            [pool[i], pool[j]] = [pool[j], pool[i]];
            words.push(pool[i]);
        }
    }

    return words;
}

const emptyGrid = () => Array.from({ length: SIZE }, () => Array(SIZE).fill(''));

/** In bounds, every cell empty or already the same letter, and at least one new cell. */
function canPlace(grid, word, row, col, [dr, dc]) {
    const n = word.length - 1;
    const endRow = row + dr * n;
    const endCol = col + dc * n;
    if (endRow < 0 || endRow >= SIZE || endCol < 0 || endCol >= SIZE) {
        return false;
    }
    let fresh = 0;
    for (let i = 0; i <= n; i++) {
        const cell = grid[row + dr * i][col + dc * i];
        if (cell === '') {
            fresh++;
        } else if (cell !== word[i]) {
            return false;
        }
    }

    return fresh > 0;
}

/** Longest first (stable); a word that cannot be placed is skipped. */
function placeWords(grid, words, rng) {
    const sorted = [...words].sort((a, b) => b.length - a.length);
    const placed = [];
    for (const word of sorted) {
        for (let attempt = 0; attempt < MAX_ATTEMPTS; attempt++) {
            const dir = DIRECTIONS[rng.int(8)];
            const row = rng.int(SIZE);
            const col = rng.int(SIZE);
            if (canPlace(grid, word, row, col, dir)) {
                const n = word.length - 1;
                for (let i = 0; i <= n; i++) {
                    grid[row + dir[0] * i][col + dir[1] * i] = word[i];
                }
                placed.push({ word, cells: [row, col, row + dir[0] * n, col + dir[1] * n] });
                break;
            }
        }
    }

    return placed;
}

/** Places the words with "<seed>", "<seed>#1", … until all fit; else the attempt that placed most. */
function layOut(words, seed, tries) {
    let best = null;
    for (let k = 0; k < tries; k++) {
        const grid = emptyGrid();
        const placed = placeWords(grid, words, createRng(k === 0 ? seed : `${seed}#${k}`));
        if (!best || placed.length > best.placed.length) {
            best = { grid, placed };
        }
        if (placed.length === words.length) {
            break;
        }
    }

    return best;
}

/**
 * The round seed picks the names and a base layout; a per-attempt layout seed re-places
 * exactly those names (kept only if all fit). Empty cells get random letters.
 *
 * @returns {{size: number, grid: string[][], placed: {word: string, cells: number[]}[]}}
 */
export function generate(names, seed, layoutSeed) {
    const words = pickWords(names, createRng(seed));
    let { grid, placed } = layOut(words, `${seed}:place`, PLACE_TRIES);

    if (layoutSeed) {
        const target = placed.map((p) => p.word);
        const alt = layOut(target, layoutSeed, LAYOUT_TRIES);
        if (alt.placed.length === target.length) {
            ({ grid, placed } = alt);
        }
    }

    const fill = createRng(`${layoutSeed || seed}:fill`);
    for (const row of grid) {
        for (let c = 0; c < SIZE; c++) {
            if (row[c] === '') {
                row[c] = ALPHABET[fill.int(ALPHABET.length)];
            }
        }
    }

    return { size: SIZE, grid, placed };
}
