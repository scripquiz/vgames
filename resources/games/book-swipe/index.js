// Book Swipe — game module for the Viviliam Games loader.
// Contract: init(el, ctx) / destroy(); ctx = {seed, mode, config, onFinish}.
// Books appear one at a time; swipe Old Testament books left and New Testament books right.
// seed fixes the order books appear in, so BookSwipeVerifier can replay the swipe log.
import books from './books.json';
import { createRng } from '../word-search/generator.js';
import { soundIcon } from '../icons.js';
import './book-swipe.css';

/** Keep every constant below in step with App\Games\Verifiers\BookSwipeVerifier. */
export const CORRECT_POINTS = 10;
export const WRONG_POINTS = -10;
export const EXPIRED_POINTS = -2;
export const STREAK_BONUS = 2;
export const STREAK_CAP = 10;

const ALL = [...books.ot.map((name) => ({ name, ot: true })), ...books.nt.map((name) => ({ name, ot: false }))];
const BASE_SPAWN_MS = 1500;
const MIN_SPAWN_MS = 800; // keep in step with BookSwipeVerifier::MIN_SPAWN_MS
const BASE_LIFE_MS = 3000;
const MIN_LIFE_MS = 1800;
const RAMP_MS = 150000; // spawn gap and book lifetime shrink linearly over this long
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

const MUTE_KEY = 'vgames.book-swipe.muted';
const BEST_KEY = 'vgames.book-swipe.best';
const prefersReducedMotion = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;
const readStore = (key) => {
    try {
        return localStorage.getItem(key);
    } catch {
        return null;
    }
};
const writeStore = (key, value) => {
    try {
        localStorage.setItem(key, value);
    } catch {
        /* private mode: ignore */
    }
};

/** Tiny WebAudio synth, so the game needs no sound files. Created on the first tap (browsers require a gesture). */
function createSynth() {
    let ac = null;
    const tone = (freq, dur, { type = 'sine', delay = 0, vol = 0.12 } = {}) => {
        if (!ac) return;
        const t0 = ac.currentTime + delay;
        const osc = ac.createOscillator();
        const gain = ac.createGain();
        osc.type = type;
        osc.frequency.setValueAtTime(freq, t0);
        gain.gain.setValueAtTime(0.0001, t0);
        gain.gain.exponentialRampToValueAtTime(vol, t0 + 0.01);
        gain.gain.exponentialRampToValueAtTime(0.0001, t0 + dur);
        osc.connect(gain).connect(ac.destination);
        osc.start(t0);
        osc.stop(t0 + dur + 0.02);
    };
    return {
        unlock() {
            if (!ac) {
                const Ctor = window.AudioContext || window.webkitAudioContext;
                if (Ctor) ac = new Ctor();
            }
            if (ac?.state === 'suspended') ac.resume();
        },
        correct: (streak) => {
            const base = 520 + Math.min(streak, 8) * 30;
            tone(base, 0.12, { type: 'triangle' });
            tone(base * 1.5, 0.16, { type: 'triangle', delay: 0.07 });
        },
        wrong: () => {
            tone(190, 0.22, { type: 'sawtooth', vol: 0.09 });
            tone(140, 0.26, { type: 'sawtooth', delay: 0.1, vol: 0.09 });
        },
        missed: () => tone(260, 0.14, { type: 'sine', vol: 0.08 }),
        finish: () => [523, 659, 784, 1047].forEach((f, i) => tone(f, 0.22, { type: 'triangle', delay: i * 0.11 })),
        close() {
            ac?.close?.();
            ac = null;
        },
    };
}

/** Short confetti burst on a full-screen canvas. Returns a stop function. */
function confetti() {
    const canvas = h('canvas', 'bs-confetti');
    canvas.width = window.innerWidth;
    canvas.height = window.innerHeight;
    document.body.append(canvas);
    const ctx2d = canvas.getContext('2d');
    const colours = ['#f59e0b', '#3b82f6', '#22c55e', '#ef4444', '#a855f7', '#facc15'];
    const bits = Array.from({ length: 110 }, () => ({
        x: Math.random() * canvas.width,
        y: -20 - Math.random() * canvas.height * 0.4,
        vx: (Math.random() - 0.5) * 3,
        vy: 2 + Math.random() * 3.5,
        size: 5 + Math.random() * 6,
        rot: Math.random() * Math.PI,
        vr: (Math.random() - 0.5) * 0.3,
        colour: colours[Math.floor(Math.random() * colours.length)],
    }));
    let raf = 0;
    const startedAt = performance.now();
    const stop = () => {
        cancelAnimationFrame(raf);
        canvas.remove();
    };
    const frame = (t) => {
        ctx2d.clearRect(0, 0, canvas.width, canvas.height);
        for (const b of bits) {
            b.x += b.vx;
            b.y += b.vy;
            b.rot += b.vr;
            ctx2d.save();
            ctx2d.translate(b.x, b.y);
            ctx2d.rotate(b.rot);
            ctx2d.fillStyle = b.colour;
            ctx2d.fillRect(-b.size / 2, -b.size / 4, b.size, b.size / 2);
            ctx2d.restore();
        }
        if (t - startedAt > 3500) stop();
        else raf = requestAnimationFrame(frame);
    };
    raf = requestAnimationFrame(frame);
    return stop;
}

/** Restart a one-shot CSS animation class. */
function replay(node, className) {
    node.classList.remove(className);
    void node.offsetWidth;
    node.classList.add(className);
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
    const scorePill = h('span', 'bs-pill bs-pill--score');
    scorePill.append(scoreEl);
    const streakEl = h('span', 'bs-streak');
    const timerEl = h('span', 'bs-timer', clock(timeLimitMs));
    const timerPill = h('span', 'bs-pill bs-pill--timer');
    timerPill.append(timerEl);
    const muteBtn = h('button', 'bs-mute');
    muteBtn.type = 'button';
    const lead = h('span', 'bs-lead');
    lead.append(scorePill, streakEl);
    const tools = h('span', 'bs-tools');
    tools.append(muteBtn);
    bar.append(lead, timerPill, tools);
    const field = h('div', 'bs-field');
    const left = h('div', 'bs-side bs-side--left', '← பழைய ஏற்பாடு');
    const right = h('div', 'bs-side bs-side--right', 'புதிய ஏற்பாடு →');
    const hint = h('div', 'bs-hint', '← swipe →');
    const banner = h('div', 'bs-banner');
    field.append(left, right, hint, banner);
    root.append(bar, field);
    el.append(root);

    const reduced = prefersReducedMotion();
    const synth = createSynth();
    let muted = readStore(MUTE_KEY) === '1';
    const paintMute = () => {
        muteBtn.innerHTML = soundIcon(muted);
        muteBtn.dataset.muted = String(muted);
        muteBtn.setAttribute('aria-label', muted ? 'Unmute' : 'Mute');
    };
    paintMute();
    muteBtn.addEventListener('click', () => {
        muted = !muted;
        writeStore(MUTE_KEY, muted ? '1' : '0');
        paintMute();
        synth.unlock();
    });
    root.addEventListener('pointerdown', () => synth.unlock());

    const s = (state = {
        root, el, field, ctx, timeLimitMs, rng,
        startedAt: performance.now(),
        queue: [], last: -1, outcomes: [], moves: [], streak: 0, bestStreak: 0, spawned: 0, pace: 0,
        spawnMs: BASE_SPAWN_MS, lifeMs: BASE_LIFE_MS,
        active: new Set(), cleanups: [() => synth.close()], timers: [], finished: false,
    });

    const now = () => Math.min(timeLimitMs, Math.round(performance.now() - s.startedAt));

    function setTint(l, r) {
        field.style.setProperty('--bs-l', String(l));
        field.style.setProperty('--bs-r', String(r));
    }

    let shownStreak = 0;
    function render() {
        scoreEl.textContent = String(scoreFor(s.outcomes));
        replay(scorePill, 'bs-pill--bump');
        streakEl.textContent = s.streak >= 2 ? `🔥 ×${s.streak}` : '';
        streakEl.dataset.heat = s.streak >= 8 ? '3' : s.streak >= 5 ? '2' : s.streak >= 2 ? '1' : '0';
        if (s.streak > shownStreak && s.streak >= 2) replay(streakEl, 'bs-streak--grow');
        shownStreak = s.streak;
    }

    /** A floating "+14" / "−10" / "−2" at the card's centre. */
    function floatPop(box, text, tone) {
        const pop = h('div', `bs-pop bs-pop--${tone}`, text);
        field.append(pop);
        // The card is often released at (or past) a field edge, which would clip the pop; keep it fully inside.
        const half = pop.offsetWidth / 2 + 8;
        const x = Math.min(Math.max(box.x + box.w / 2, half), Math.max(half, field.clientWidth - half));
        const y = Math.min(Math.max(box.y, 48), Math.max(48, field.clientHeight - 48));
        pop.style.left = `${x}px`;
        pop.style.top = `${y}px`;
        pop.addEventListener('animationend', () => pop.remove(), { once: true });
        setTimeout(() => pop.remove(), 1200);
    }

    function resolve(card, kind, dir) {
        if (s.finished || card.resolved) return;
        card.resolved = true;
        clearTimeout(card.expireTimer);
        s.active.delete(card);
        const fieldBox = field.getBoundingClientRect();
        const r = card.el.getBoundingClientRect();
        const box = { x: r.left - fieldBox.left, y: r.top - fieldBox.top, w: r.width };
        const gained = CORRECT_POINTS + STREAK_BONUS * Math.min(s.streak, STREAK_CAP);
        s.outcomes.push(kind);
        s.streak = kind === 'c' ? s.streak + 1 : 0;
        s.bestStreak = Math.max(s.bestStreak, s.streak);
        setTint(0, 0);
        card.el.classList.remove('bs-book--drag');
        if (kind === 'c') {
            floatPop(box, `+${gained}`, 'good');
            if (!muted) synth.correct(s.streak);
        } else if (kind === 'w') {
            floatPop(box, `−${-WRONG_POINTS}`, 'bad');
            if (!reduced) replay(field, 'bs-shake');
            if (!muted) synth.wrong();
        } else {
            floatPop(box, `−${-EXPIRED_POINTS}`, 'miss');
            if (!muted) synth.missed();
        }
        s.moves.push({ n: card.n, d: kind === 'x' ? 'x' : dir, t: now() });
        card.el.classList.add(kind === 'c' ? 'bs-book--good' : 'bs-book--bad');
        card.el.classList.add(kind === 'x' ? 'bs-book--out-expire' : dir === 'l' ? 'bs-book--out-left' : 'bs-book--out-right');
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
        // Safe area keeps cards off the edges and clear of the bottom side labels.
        const padSide = 10;
        const padTop = 10;
        const padBottom = 40;
        const minX = padSide;
        const minY = padTop;
        const maxX = Math.max(minX, field.clientWidth - w - padSide);
        const maxY = Math.max(minY, field.clientHeight - hgt - padBottom);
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
            const x = Math.round(minX + Math.random() * (maxX - minX));
            const y = Math.round(minY + Math.random() * (maxY - minY));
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
            node.classList.add('bs-book--drag');
            hint.remove();
        };
        const move = (e) => {
            if (!dragging || card.resolved) return;
            const dx = e.clientX - sx;
            const dy = e.clientY - sy;
            const tilt = reduced ? 0 : Math.max(-14, Math.min(14, dx / 8));
            node.style.transform = `translate(${dx}px, ${dy}px) rotate(${tilt}deg) scale(1.04)`;
            const pull = Math.min(1, Math.abs(dx) / (MIN_SWIPE_PX * 2));
            setTint(dx < 0 ? pull : 0, dx > 0 ? pull : 0);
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
                node.classList.remove('bs-book--drag');
                setTint(0, 0);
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
        const previousBest = Number(readStore(BEST_KEY)) || 0;
        const isBest = score > 0 && score > previousBest;
        if (isBest) writeStore(BEST_KEY, String(score));

        const overlay = h('div', 'bs-overlay');
        const card = h('div', 'bs-result');
        const pointsEl = h('div', 'bs-result-points', reduced ? String(score) : '0');
        card.append(h('h2', 'bs-result-title', "Time's up!"), pointsEl);
        if (isBest) card.append(h('div', 'bs-result-best', '★ New personal best!'));
        const dl = h('dl', 'bs-result-list');
        for (const [label, value] of [['Correct', correct], ['Wrong', wrong], ['Missed', missed], ['Best streak', s.bestStreak]]) {
            dl.append(h('dt', '', label), h('dd', '', String(value)));
        }
        const slot = h('div', 'bs-result-slot');
        slot.dataset.resultSlot = '';
        const closeBtn = h('button', 'bs-result-close', 'Close');
        closeBtn.type = 'button';
        closeBtn.addEventListener('click', () => overlay.remove());
        slot.append(closeBtn);
        card.append(dl, slot);
        overlay.append(card);
        root.append(overlay);

        if (!muted) synth.finish();
        if (!reduced) {
            let raf = 0;
            const t0 = performance.now();
            const count = (t) => {
                const k = Math.min(1, (t - t0) / 900);
                pointsEl.textContent = String(Math.round(score * (1 - (1 - k) ** 3)));
                if (k < 1) raf = requestAnimationFrame(count);
            };
            raf = requestAnimationFrame(count);
            s.cleanups.push(() => cancelAnimationFrame(raf));
            if (isBest) s.cleanups.push(confetti());
        }

        ctx.onFinish?.({ score, durationMs, moves: s.moves });
    }

    render();
    scheduleSpawns();
    s.tickTimer = setInterval(() => {
        const left = timeLimitMs - now();
        timerEl.textContent = clock(left);
        timerPill.classList.toggle('bs-pill--low', left <= 10000);
        const pace = Math.floor(ramp() * 4);
        if (pace > s.pace) {
            s.pace = pace;
            field.dataset.pace = String(pace);
            banner.replaceChildren(h('span', 'bs-banner-ta', 'வேகம்!'), h('span', 'bs-banner-en', 'Faster!'));
            replay(banner, 'bs-banner--show');
        }
        if (left <= 0) finish();
    }, 250);
}

export function destroy() {
    const s = state;
    if (!s) return;
    clearTimeout(s.spawnTimer);
    clearInterval(s.tickTimer);
    s.active.forEach((c) => clearTimeout(c.expireTimer));
    s.cleanups.forEach((fn) => fn());
    s.root.remove();
    state = null;
}
