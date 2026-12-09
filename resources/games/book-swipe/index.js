// Book Swipe — game module for the Viviliam Games loader.
// Contract: init(el, ctx) / destroy(); ctx = {seed, mode, config, onFinish}.
// Books appear one at a time; swipe Old Testament books left and New Testament books right.
// seed fixes the order books appear in, so BookSwipeVerifier can replay the swipe log.
import books from './books.json';
import { createRng } from '../word-search/generator.js';
import './book-swipe.css';

/** Keep every constant below in step with App\Games\Verifiers\BookSwipeVerifier. */
export const CORRECT_POINTS = 10;
export const WRONG_POINTS = -10;
export const EXPIRED_POINTS = -2;
export const STREAK_BONUS = 2;
export const STREAK_CAP = 10;

const ALL = [...books.ot.map((name) => ({ name, ot: true })), ...books.nt.map((name) => ({ name, ot: false }))];
const BASE_SPAWN_MS = 1500;
const MIN_SPAWN_MS = 1100;
const BASE_LIFE_MS = 3000;
const MIN_LIFE_MS = 2500;
const RAMP_MS = 120000; // spawn gap and book lifetime shrink linearly over this long
const MIN_SWIPE_PX = 60;

let state = null;

const randomSeed = () => Array.from(crypto.getRandomValues(new Uint8Array(8)), (b) => b.toString(16).padStart(2, '0')).join('');
const clock = (ms) => {
    const s = Math.max(0, Math.ceil(ms / 1000));
    return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
};

/** Next book index: all 66 books in a shuffled cycle, never the same book twice in a row. Keep in step with BookSwipeVerifier::sequence(). */
function drawBook(rng, s) {
    if (!s.queue.length) {
        const cycle = ALL.map((_, i) => i);
        for (let i = cycle.length - 1; i > 0; i--) {
            const j = rng.int(i + 1);
            [cycle[i], cycle[j]] = [cycle[j], cycle[i]];
        }
        if (cycle[0] === s.last) [cycle[0], cycle[1]] = [cycle[1], cycle[0]];
        s.queue = cycle;
    }
    s.last = s.queue.shift();
    return s.last;
}

function h(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
}

/**
 * Points for a list of outcomes: 'c' correct, 'w' wrong swipe, 'x' expired.
 * A correct swipe earns 10 plus 2 per correct swipe already in the streak (up to 10);
 * a wrong swipe or an expiry ends the streak. Never below zero.
 */
export function scoreFor(outcomes) {
    let points = 0;
    let streak = 0;
    for (const o of outcomes) {
        if (o === 'c') {
            points += CORRECT_POINTS + STREAK_BONUS * Math.min(streak, STREAK_CAP);
            streak++;
        } else {
            points += o === 'w' ? WRONG_POINTS : EXPIRED_POINTS;
            streak = 0;
        }
    }
    return Math.max(0, points);
}

export function init(el, ctx = {}) {
    destroy();
    el.replaceChildren();

    const timeLimitMs = (Number(ctx.config?.time_limit) || 180) * 1000;
    const rng = createRng(ctx.seed ?? randomSeed());

    const root = h('div', 'bs-root');
    const bar = h('div', 'bs-bar');
    const scoreEl = h('span', 'bs-score', '0');
    const streakEl = h('span', 'bs-streak');
    const timerEl = h('span', 'bs-timer', clock(timeLimitMs));
    bar.append(scoreEl, streakEl, timerEl);
    const field = h('div', 'bs-field');
    const left = h('div', 'bs-side bs-side--left', '← பழைய ஏற்பாடு');
    const right = h('div', 'bs-side bs-side--right', 'புதிய ஏற்பாடு →');
    field.append(left, right);
    root.append(bar, field);
    el.append(root);

    const s = (state = {
        root, el, field, ctx, timeLimitMs, rng,
        startedAt: performance.now(),
        queue: [], last: -1, outcomes: [], moves: [], streak: 0, spawned: 0,
        spawnMs: BASE_SPAWN_MS, lifeMs: BASE_LIFE_MS,
        active: new Set(), cleanups: [], timers: [], finished: false,
    });

    const now = () => Math.min(timeLimitMs, Math.round(performance.now() - s.startedAt));

    function render() {
        scoreEl.textContent = String(scoreFor(s.outcomes));
        streakEl.textContent = s.streak >= 2 ? `🔥 ${s.streak}` : '';
    }

    function resolve(card, kind, dir) {
        if (s.finished || card.resolved) return;
        card.resolved = true;
        clearTimeout(card.expireTimer);
        s.active.delete(card);
        s.outcomes.push(kind);
        s.streak = kind === 'c' ? s.streak + 1 : 0;
        s.moves.push({ n: card.n, d: kind === 'x' ? 'x' : dir, t: now() });
        card.el.classList.add(kind === 'c' ? 'bs-book--good' : 'bs-book--bad');
        if (kind !== 'x') card.el.classList.add(dir === 'l' ? 'bs-book--out-left' : 'bs-book--out-right');
        card.el.addEventListener('animationend', () => card.el.remove(), { once: true });
        setTimeout(() => card.el.remove(), 700);
        render();
    }

    function spawn() {
        if (s.finished) return;
        const cap = field.clientWidth < 480 ? 3 : 5;
        if (s.active.size >= cap) return;

        // The next book is drawn once and kept until a free spot is found, so the seeded order never skips.
        s.next ??= ALL[drawBook(rng, s)];
        const book = s.next;
        const node = h('div', 'bs-book');
        node.append(h('div', 'bs-book-name', book.name));
        node.style.visibility = 'hidden';
        field.append(node);

        const w = node.offsetWidth;
        const hgt = node.offsetHeight;
        const maxX = Math.max(0, field.clientWidth - w);
        const maxY = Math.max(0, field.clientHeight - hgt);
        const fieldBox = field.getBoundingClientRect();
        const taken = [...field.querySelectorAll('.bs-book')]
            .filter((other) => other !== node)
            .map((other) => {
                const r = other.getBoundingClientRect();
                return { x: r.left - fieldBox.left, y: r.top - fieldBox.top, w: r.width, h: r.height };
            });
        const gap = 8;
        let spot = null;
        for (let i = 0; i < 40 && !spot; i++) {
            const x = Math.round(Math.random() * maxX);
            const y = Math.round(Math.random() * maxY);
            const clear = taken.every((t) => x + w + gap <= t.x || t.x + t.w + gap <= x || y + hgt + gap <= t.y || t.y + t.h + gap <= y);
            if (clear) spot = { x, y };
        }
        if (!spot) {
            node.remove();
            return;
        }
        node.style.left = `${spot.x}px`;
        node.style.top = `${spot.y}px`;
        node.style.visibility = '';
        s.next = null;
        const n = s.spawned++;

        const card = { n, book, el: node, resolved: false, expireTimer: 0 };
        card.expireTimer = setTimeout(() => resolve(card, 'x'), s.lifeMs);
        s.active.add(card);
        attachSwipe(card);
    }

    function attachSwipe(card) {
        const node = card.el;
        let sx = 0;
        let sy = 0;
        let dragging = false;
        const down = (e) => {
            dragging = true;
            sx = e.clientX;
            sy = e.clientY;
            node.setPointerCapture?.(e.pointerId);
        };
        const move = (e) => {
            if (!dragging || card.resolved) return;
            node.style.transform = `translate(${e.clientX - sx}px, ${e.clientY - sy}px)`;
        };
        const up = (e) => {
            if (!dragging) return;
            dragging = false;
            const dx = e.clientX - sx;
            const dy = e.clientY - sy;
            if (!card.resolved && Math.abs(dx) >= MIN_SWIPE_PX && Math.abs(dx) > Math.abs(dy)) {
                const dir = dx < 0 ? 'l' : 'r';
                resolve(card, card.book.ot === (dir === 'l') ? 'c' : 'w', dir);
            } else {
                node.style.transform = '';
            }
        };
        node.addEventListener('pointerdown', down);
        node.addEventListener('pointermove', move);
        node.addEventListener('pointerup', up);
        node.addEventListener('pointercancel', up);
    }

    const ramp = () => Math.min(1, (performance.now() - s.startedAt) / RAMP_MS);

    function scheduleSpawns() {
        if (s.finished) return;
        const t = ramp();
        s.lifeMs = Math.round(BASE_LIFE_MS - (BASE_LIFE_MS - MIN_LIFE_MS) * t);
        s.spawnTimer = setTimeout(() => {
            spawn();
            scheduleSpawns();
        }, Math.round(BASE_SPAWN_MS - (BASE_SPAWN_MS - MIN_SPAWN_MS) * t));
    }

    function finish() {
        if (s.finished) return;
        s.finished = true;
        clearTimeout(s.spawnTimer);
        clearInterval(s.tickTimer);
        s.active.forEach((c) => clearTimeout(c.expireTimer));
        s.active.clear();

        const score = scoreFor(s.outcomes);
        const durationMs = now();
        const correct = s.outcomes.filter((o) => o === 'c').length;
        const wrong = s.outcomes.filter((o) => o === 'w').length;
        const missed = s.outcomes.filter((o) => o === 'x').length;

        const overlay = h('div', 'bs-overlay');
        const card = h('div', 'bs-result');
        card.append(h('h2', 'bs-result-title', "Time's up!"), h('div', 'bs-result-points', String(score)));
        const dl = h('dl', 'bs-result-list');
        for (const [label, value] of [['Correct', correct], ['Wrong', wrong], ['Missed', missed]]) {
            dl.append(h('dt', '', label), h('dd', '', String(value)));
        }
        const slot = h('div', 'bs-result-slot');
        slot.dataset.resultSlot = '';
        card.append(dl, slot);
        overlay.append(card);
        root.append(overlay);

        ctx.onFinish?.({ score, durationMs, moves: s.moves });
    }

    render();
    scheduleSpawns();
    s.tickTimer = setInterval(() => {
        const left = timeLimitMs - now();
        timerEl.textContent = clock(left);
        timerEl.classList.toggle('bs-timer--low', left <= 10000);
        if (left <= 0) finish();
    }, 250);
}

export function destroy() {
    const s = state;
    if (!s) return;
    clearTimeout(s.spawnTimer);
    clearInterval(s.tickTimer);
    s.active.forEach((c) => clearTimeout(c.expireTimer));
    s.root.remove();
    state = null;
}
