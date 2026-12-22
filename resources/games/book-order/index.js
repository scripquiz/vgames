// Book Order (புத்தக வரிசை): put four Bible books into their Bible order.
// Contract: init(el, ctx) / destroy(); ctx = {seed, mode, config, onFinish}.
// Moves: one per question, {q, order: [book index...] | null, t: ms spent}; order is null for a
// skip or a timeout. BookOrderVerifier redraws the same sets from the seed and rescores.
import books from '../book-tap/books.json';
import booksEn from './books.en.json';
import { createRng } from '../word-search/generator.js';
import './book-order.css';

export const QUESTION_COUNT = 10;
export const BOOKS_PER_QUESTION = 4;
export const CORRECT_POINTS = 50;
/** The longest a wrong-answer reveal stays up before moving on; the verifier allows for it. */
export const REVEAL_MS = 8000;
const ADVANCE_MS = 1200;
const LOW_MS = 5000;
const MIN_MS = 500;
const BEST_KEY = 'vgames.book-order.best';

/** Book names by language; ctx.config.language picks one ('ta' unless 'en'). */
const NAMES_BY_LANGUAGE = {
    ta: [...books.ot, ...books.nt],
    en: [...booksEn.ot, ...booksEn.nt],
};
const BOOK_COUNT = NAMES_BY_LANGUAGE.ta.length;
const OT_COUNT = books.ot.length;

const TEXT = {
    ta: { right: 'சரி!', results: ['மிகச் சிறப்பு!', 'அருமை!', 'நன்று!', 'கற்றுக்கொள்ளுங்கள்!'] },
    en: { right: 'Correct!', results: ['Excellent!', 'Great job!', 'Well done!', 'Keep learning!'] },
};

let state = null;

const randomSeed = () => Array.from(crypto.getRandomValues(new Uint8Array(8)), (b) => b.toString(16).padStart(2, '0')).join('');

/** Four distinct books per question, never already in order. Mirrored in BookOrderVerifier. */
export function questionSets(seed) {
    const rng = createRng(`${seed}:sets`);
    const sets = [];
    for (let q = 0; q < QUESTION_COUNT; q++) {
        const pool = Array.from({ length: BOOK_COUNT }, (_, i) => i);
        for (let i = 0; i < BOOKS_PER_QUESTION; i++) {
            const j = i + rng.int(pool.length - i);
            [pool[i], pool[j]] = [pool[j], pool[i]];
        }
        const set = pool.slice(0, BOOKS_PER_QUESTION);
        if (set.every((v, i) => i === 0 || set[i - 1] < v)) [set[0], set[1]] = [set[1], set[0]];
        sets.push(set);
    }
    return sets;
}

const sorted = (set) => [...set].sort((a, b) => a - b);

export function pointsFor(set, order, t, limitMs) {
    if (!Array.isArray(order)) return 0;
    const want = sorted(set);
    if (order.length !== want.length || order.some((v, i) => v !== want[i])) return 0;
    return CORRECT_POINTS + Math.max(0, Math.floor((limitMs - t) / 1000));
}

export function scoreFor(sets, moves, limitMs) {
    return moves.reduce((sum, m, i) => sum + pointsFor(sets[i], m.order, m.t, limitMs), 0);
}

function h(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
}

const prefersReducedMotion = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;

function readStore(key) {
    try {
        return window.localStorage.getItem(key);
    } catch {
        return null;
    }
}

function writeStore(key, value) {
    try {
        window.localStorage.setItem(key, value);
    } catch {
        // Private mode or storage full: the best score just isn't remembered.
    }
}

function icon(path) {
    const ns = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(ns, 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('aria-hidden', 'true');
    const p = document.createElementNS(ns, 'path');
    p.setAttribute('d', path);
    svg.append(p);
    return svg;
}

function confetti() {
    const canvas = h('canvas', 'bo-confetti');
    document.body.append(canvas);
    const c2d = canvas.getContext('2d');
    const colours = ['#f59e0b', '#3b82f6', '#22c55e', '#ef4444', '#a855f7', '#facc15'];
    const size = () => {
        canvas.width = window.innerWidth;
        canvas.height = window.innerHeight;
    };
    size();
    const bits = Array.from({ length: 110 }, () => ({
        x: Math.random() * canvas.width,
        y: -20 - Math.random() * canvas.height * 0.5,
        vx: (Math.random() - 0.5) * 3,
        vy: 2 + Math.random() * 3,
        r: Math.random() * Math.PI,
        vr: (Math.random() - 0.5) * 0.3,
        w: 6 + Math.random() * 6,
        c: colours[Math.floor(Math.random() * colours.length)],
    }));
    const started = performance.now();
    let raf = 0;
    const tick = (now) => {
        c2d.clearRect(0, 0, canvas.width, canvas.height);
        for (const b of bits) {
            b.x += b.vx;
            b.y += b.vy;
            b.r += b.vr;
            c2d.save();
            c2d.translate(b.x, b.y);
            c2d.rotate(b.r);
            c2d.fillStyle = b.c;
            c2d.fillRect(-b.w / 2, -b.w / 4, b.w, b.w / 2);
            c2d.restore();
        }
        if (now - started < 3500) raf = requestAnimationFrame(tick);
        else stop();
    };
    const stop = () => {
        cancelAnimationFrame(raf);
        canvas.remove();
    };
    raf = requestAnimationFrame(tick);
    return stop;
}

function resultMessage(score, max, messages) {
    const pct = max > 0 ? score / max : 0;
    if (pct >= 0.8) return messages[0];
    if (pct >= 0.6) return messages[1];
    if (pct >= 0.4) return messages[2];
    return messages[3];
}

export function init(el, ctx = {}) {
    destroy();
    el.replaceChildren();

    const limitMs = (Number(ctx.config?.time_limit) || 30) * 1000;
    const language = ctx.config?.language === 'en' ? 'en' : 'ta';
    const NAMES = NAMES_BY_LANGUAGE[language];
    const text = TEXT[language];
    const bestKey = language === 'en' ? `${BEST_KEY}.en` : BEST_KEY;
    const seed = ctx.seed ?? randomSeed();
    const sets = questionSets(seed);
    const reduced = prefersReducedMotion();

    const root = h('div', language === 'en' ? 'bo-root bo-root--en' : 'bo-root');
    root.lang = language;
    el.append(root);

    const s = { el, root, timers: [], cleanups: [], raf: 0 };
    state = s;

    const later = (fn, ms) => {
        const id = setTimeout(() => {
            s.timers = s.timers.filter((t) => t !== id);
            if (state === s) fn();
        }, ms);
        s.timers.push(id);
        return id;
    };

    // Head: progress, dots, score, then the timer bar. Sticks below the site header.
    const sticky = h('div', 'bo-sticky');
    const siteHeader = document.querySelector('body > header');
    sticky.style.top = `${siteHeader ? siteHeader.offsetHeight : 0}px`;
    const head = h('div', 'bo-head');
    const progress = h('span', 'bo-progress');
    const dots = h('div', 'bo-dots');
    dots.setAttribute('aria-hidden', 'true');
    const dotEls = sets.map(() => dots.appendChild(h('span', 'bo-dot')));
    const scoreEl = h('span', 'bo-score', '0');
    scoreEl.setAttribute('aria-label', 'Score');
    head.append(progress, dots, scoreEl);
    const timer = h('div', 'bo-timer');
    const track = h('div', 'bo-track');
    const fill = h('div', 'bo-fill');
    track.append(fill);
    const clockEl = h('span', 'bo-clock');
    timer.append(track, clockEl);
    sticky.append(head, timer);

    const stage = h('div', 'bo-stage');
    root.append(sticky, stage);

    const moves = [];
    let total = 0;
    const startedAt = performance.now();

    const setClock = (left) => {
        fill.style.transform = `scaleX(${Math.max(0, left) / limitMs})`;
        clockEl.textContent = `${Math.ceil(Math.max(0, left) / 1000)}s`;
        timer.classList.toggle('is-low', left <= LOW_MS);
    };

    const ask = (index) => {
        const set = sets[index];
        let order = [...set];
        let locked = false;

        progress.textContent = `${index + 1} / ${QUESTION_COUNT}`;
        dotEls.forEach((d, i) => d.classList.toggle('is-current', i === index));

        const title = h('h2', 'bo-title', 'Put them in Bible order');
        const list = h('ol', 'bo-list');
        list.setAttribute('aria-label', 'Books, first in the Bible on top');
        const hint = h('p', 'bo-hint', 'Hold and drag a book');
        const actions = h('div', 'bo-actions');
        const submit = h('button', 'bo-btn bo-btn--primary', 'Submit');
        submit.type = 'button';
        const skip = h('button', 'bo-btn bo-btn--ghost', 'Skip');
        skip.type = 'button';
        actions.append(submit, skip);

        const rows = new Map();
        for (const idx of set) {
            const row = h('li', 'bo-item');
            row.dataset.idx = String(idx);
            const grip = h('span', 'bo-grip');
            grip.append(icon('M9 6h.01M15 6h.01M9 12h.01M15 12h.01M9 18h.01M15 18h.01'));
            row.tabIndex = 0;
            row.setAttribute('aria-label', `${NAMES[idx]}. Arrow up or down to move.`);
            row.append(grip, h('span', 'bo-name', NAMES[idx]));
            // Keyboard: arrow up / down moves the focused book one place.
            row.addEventListener('keydown', (e) => {
                if (e.key !== 'ArrowUp' && e.key !== 'ArrowDown') return;
                e.preventDefault();
                shift(idx, e.key === 'ArrowUp' ? -1 : 1);
            });
            rows.set(idx, row);
            list.append(row);
        }

        const sync = () => {
            order.forEach((idx) => list.append(rows.get(idx)));
        };

        const shift = (idx, by) => {
            if (locked) return;
            const from = order.indexOf(idx);
            const to = from + by;
            if (to < 0 || to >= order.length) return;
            [order[from], order[to]] = [order[to], order[from]];
            sync();
            rows.get(idx).focus();
        };

        // Drag: the row follows the pointer; it swaps into a neighbour's place once past its middle.
        let drag = null;
        list.addEventListener('pointerdown', (e) => {
            const row = e.target.closest('.bo-item');
            if (locked || !row || e.target.closest('button') || e.button > 0) return;
            e.preventDefault();
            row.setPointerCapture(e.pointerId);
            drag = { row, idx: Number(row.dataset.idx), id: e.pointerId, y: e.clientY };
            row.classList.add('is-dragging');
        });
        list.addEventListener('pointermove', (e) => {
            if (!drag || e.pointerId !== drag.id) return;
            const { row, idx } = drag;
            row.style.transform = '';
            const from = order.indexOf(idx);
            let to = from;
            order.forEach((other, i) => {
                if (other === idx) return;
                const r = rows.get(other).getBoundingClientRect();
                const mid = r.top + r.height / 2;
                if (i < from && e.clientY < mid) to = Math.min(to, i);
                if (i > from && e.clientY > mid) to = Math.max(to, i);
            });
            if (to !== from) {
                order.splice(from, 1);
                order.splice(to, 0, idx);
                sync();
            }
            const r = row.getBoundingClientRect();
            row.style.transform = `translateY(${e.clientY - (r.top + r.height / 2)}px)`;
        });
        const endDrag = (e) => {
            if (!drag || e.pointerId !== drag.id) return;
            drag.row.classList.remove('is-dragging');
            drag.row.style.transform = '';
            drag = null;
        };
        list.addEventListener('pointerup', endDrag);
        list.addEventListener('pointercancel', endDrag);

        sync();
        stage.replaceChildren(title, list, hint, actions);

        const top = stage.getBoundingClientRect().top - (siteHeader ? siteHeader.offsetHeight : 0) - sticky.offsetHeight;
        if (top < 0) window.scrollBy({ top: top - 8, behavior: 'auto' });

        const shownAt = performance.now();
        const tick = () => {
            const left = limitMs - (performance.now() - shownAt);
            setClock(left);
            if (left <= 0) settle(null, limitMs);
            else s.raf = requestAnimationFrame(tick);
        };
        setClock(limitMs);
        s.raf = requestAnimationFrame(tick);

        const settle = (answer, spent) => {
            if (locked) return;
            locked = true;
            cancelAnimationFrame(s.raf);
            if (drag) endDrag({ pointerId: drag.id });
            const t = Math.round(spent);
            const move = { q: index, order: answer, t };
            moves.push(move);
            const points = pointsFor(set, answer, t, limitMs);
            total += points;
            scoreEl.textContent = String(total);
            dotEls[index].classList.remove('is-current');
            dotEls[index].classList.add(points > 0 ? 'is-right' : 'is-wrong');

            const next = () => (index + 1 < QUESTION_COUNT ? ask(index + 1) : finish());

            if (points > 0) {
                list.classList.add('is-right');
                actions.replaceChildren(h('p', 'bo-flash bo-flash--right', `${text.right} +${points}`));
                later(next, ADVANCE_MS);
                return;
            }
            reveal(set, answer, next);
        };

        submit.addEventListener('click', () => {
            settle([...order], Math.min(limitMs, Math.max(MIN_MS, performance.now() - shownAt)));
        });
        skip.addEventListener('click', () => settle(null, Math.min(limitMs, performance.now() - shownAt)));
    };

    const reveal = (set, answer, next) => {
        const want = sorted(set);
        const banner = h('div', 'bo-banner');
        banner.setAttribute('role', 'status');
        banner.append(icon('M15 9l-6 6M9 9l6 6'), h('span', '', answer ? 'Not quite — 0 points' : 'Skipped — 0 points'));

        const parts = [banner];
        if (answer) {
            parts.push(h('p', 'bo-label', 'Your order'));
            const yours = h('ol', 'bo-yours');
            answer.forEach((idx, i) => {
                const ok = idx === want[i];
                const row = h('li', `bo-mine ${ok ? 'is-ok' : 'is-bad'}`);
                row.append(h('span', 'bo-mark', ok ? '✓' : '✗'), h('span', 'bo-name', NAMES[idx]));
                yours.append(row);
            });
            parts.push(yours);
        }

        parts.push(h('p', 'bo-label', 'Correct order'));
        const correct = h('ol', 'bo-correct');
        want.forEach((idx, i) => {
            const row = h('li', 'bo-right');
            const testament = idx < OT_COUNT ? 'OT' : 'NT';
            row.append(h('span', 'bo-num', String(i + 1)), h('span', 'bo-name', NAMES[idx]), h('span', 'bo-idx', `#${idx + 1} · ${testament}`));
            correct.append(row);
        });
        parts.push(correct);

        const go = h('button', 'bo-btn bo-btn--primary bo-next');
        go.type = 'button';
        let left = Math.ceil(REVEAL_MS / 1000);
        let done = false;
        const label = () => {
            go.textContent = `Next (${left})`;
        };
        label();
        const advance = () => {
            if (done) return;
            done = true;
            next();
        };
        go.addEventListener('click', advance);
        const countdown = () => {
            left -= 1;
            if (left <= 0) advance();
            else {
                label();
                later(countdown, 1000);
            }
        };
        later(countdown, 1000);
        parts.push(go);

        stage.replaceChildren(...parts);
        go.focus({ preventScroll: true });
    };

    const finish = () => {
        cancelAnimationFrame(s.raf);
        const durationMs = Math.round(performance.now() - startedAt);
        const score = scoreFor(sets, moves, limitMs);
        const max = QUESTION_COUNT * (CORRECT_POINTS + limitMs / 1000);
        const right = moves.filter((m, i) => pointsFor(sets[i], m.order, m.t, limitMs) > 0).length;
        const skipped = moves.filter((m) => m.order === null).length;
        const wrong = moves.length - right - skipped;

        const previousBest = Number(readStore(bestKey)) || 0;
        const isBest = score > 0 && score > previousBest;
        if (isBest) writeStore(bestKey, String(score));

        timer.hidden = true;
        progress.textContent = 'Done';

        const overlay = h('div', 'bo-overlay');
        const card = h('div', 'bo-result');
        card.setAttribute('role', 'dialog');
        card.setAttribute('aria-label', 'Results');
        const pointsEl = h('div', 'bo-result-points', reduced ? String(score) : '0');
        card.append(h('h2', 'bo-result-title', resultMessage(score, max, text.results)), pointsEl, h('p', 'bo-result-max', `out of ${max}`));
        if (isBest) card.append(h('p', 'bo-result-best', '★ New personal best!'));
        const stats = h('dl', 'bo-result-list');
        for (const [k, v] of [['Correct', right], ['Wrong', wrong], ['Skipped / timed out', skipped]]) {
            stats.append(h('dt', '', k), h('dd', '', String(v)));
        }
        card.append(stats);
        const slot = h('div', 'bo-result-slot');
        slot.dataset.resultSlot = '';
        const close = h('button', 'bo-result-close', 'Close');
        close.type = 'button';
        close.addEventListener('click', () => overlay.remove());
        slot.append(close);
        card.append(slot);
        overlay.append(card);
        root.append(overlay);

        if (!reduced) {
            const from = performance.now();
            let raf = 0;
            const step = (now) => {
                const k = Math.min(1, (now - from) / 900);
                pointsEl.textContent = String(Math.round(score * (1 - (1 - k) ** 3)));
                if (k < 1) raf = requestAnimationFrame(step);
            };
            raf = requestAnimationFrame(step);
            s.cleanups.push(() => cancelAnimationFrame(raf));
            if (isBest) s.cleanups.push(confetti());
        }

        ctx.onFinish?.({ score, durationMs, moves });
    };

    ask(0);
}

export function destroy() {
    if (!state) return;
    const s = state;
    state = null;
    cancelAnimationFrame(s.raf);
    s.timers.forEach(clearTimeout);
    s.cleanups.forEach((fn) => fn());
    s.root.remove();
}
