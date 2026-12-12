// Book Tap — game module for the Viviliam Games loader.
// Contract: init(el, ctx) / destroy(); ctx = {seed, mode, config, onFinish}.
// Several books drift on the field; tap only those of the testament shown in the banner, which switches every 30 s.
// seed fixes the phase order and the book order, so BookTapVerifier can replay the tap log.
import books from './books.json';
import { createRng } from '../word-search/generator.js';
import { soundIcon } from '../icons.js';
import './book-tap.css';

/** Keep every constant below in step with App\Games\Verifiers\BookTapVerifier. */
export const CORRECT_POINTS = 10;
export const WRONG_POINTS = -10;
export const EXPIRED_POINTS = -5; // only a target-testament book that expires uncaught
export const STREAK_BONUS = 2;
export const STREAK_CAP = 10;
export const FAST_BONUS = 3;
export const SWITCH_BONUS = 5;
export const FAST_MS = 1000;
export const PHASE_MS = 30000;
export const PHASE_COUNT = 6;
const SWITCH_GAP_MS = 500; // no spawns this long either side of a switch (visual only, not verified)

const ALL = [...books.ot.map((name) => ({ name, ot: true })), ...books.nt.map((name) => ({ name, ot: false }))];
const BASE_SPAWN_MS = 1400;
const MIN_SPAWN_MS = 800; // keep in step with BookTapVerifier::MIN_SPAWN_MS
const BASE_LIFE_MS = 3000;
const MIN_LIFE_MS = 1800;
const RAMP_MS = 120000; // spawn gap and book lifetime shrink linearly over this long

const PACE_STEPS = 5; // "Faster!" cues at 24, 48, 72 and 96 s (clear of the 30 s switches); the floor is reached at RAMP_MS

let state = null;

const randomSeed = () => Array.from(crypto.getRandomValues(new Uint8Array(8)), (b) => b.toString(16).padStart(2, '0')).join('');
const clock = (ms) => {
    const s = Math.max(0, Math.ceil(ms / 1000));
    return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
};

/** Next book index: all 66 books in a shuffled cycle, never the same book twice in a row. Keep in step with BookTapVerifier::sequence(). */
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

const MUTE_KEY = 'vgames.book-tap.muted';
const BEST_KEY = 'vgames.book-tap.best';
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
    const canvas = h('canvas', 'bt-confetti');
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
 * Testament to tap in each 30 s phase: true = New Testament. Strict alternation starting with NT
 * (NT, OT, NT, OT, NT, OT), the same for every seed.
 * Keep in step with BookTapVerifier::phaseTargets().
 */
export function phaseTargets() {
    return Array.from({ length: PHASE_COUNT }, (_, p) => p % 2 === 0);
}

/**
 * Score from resolved outcomes: {k: 'c' correct | 'w' wrong | 'x' target book expired, fast, first}.
 * Keep in step with BookTapVerifier::points().
 */
export function scoreFor(outcomes) {
    let points = 0;
    let streak = 0;
    for (const o of outcomes) {
        if (o.k === 'c') {
            points += CORRECT_POINTS + STREAK_BONUS * Math.min(streak, STREAK_CAP);
            if (o.fast) points += FAST_BONUS;
            if (o.first) points += SWITCH_BONUS;
            streak++;
        } else {
            points += o.k === 'w' ? WRONG_POINTS : EXPIRED_POINTS;
            streak = 0;
        }
    }
    return Math.max(0, points);
}

const TARGET_LABEL = {
    true: ['புதிய ஏற்பாடு', 'New Testament'],
    false: ['பழைய ஏற்பாடு', 'Old Testament'],
};

export function init(el, ctx = {}) {
    destroy();
    el.replaceChildren();

    const timeLimitMs = (Number(ctx.config?.time_limit) || 180) * 1000;
    const seed = ctx.seed ?? randomSeed();
    const rng = createRng(`${seed}:books`);
    const targets = phaseTargets(seed);

    const root = h('div', 'bt-root');
    const bar = h('div', 'bt-bar');
    const scoreEl = h('span', 'bt-score', '0');
    const scorePill = h('span', 'bt-pill bt-pill--score');
    scorePill.append(scoreEl);
    const streakEl = h('span', 'bt-streak');
    const timerEl = h('span', 'bt-timer', clock(timeLimitMs));
    const timerPill = h('span', 'bt-pill bt-pill--timer');
    timerPill.append(timerEl);
    const muteBtn = h('button', 'bt-mute');
    muteBtn.type = 'button';
    const lead = h('div', 'bt-lead');
    lead.append(scorePill, streakEl);
    const tools = h('div', 'bt-tools');
    tools.append(muteBtn);
    bar.append(lead, timerPill, tools);

    const target = h('div', 'bt-target');
    target.setAttribute('aria-live', 'polite');
    const targetTa = h('span', 'bt-target-ta');
    const targetEn = h('span', 'bt-target-en');
    const targetBar = h('span', 'bt-target-bar');
    target.append(targetTa, targetEn, targetBar);

    const field = h('div', 'bt-field');
    const banner = h('div', 'bt-banner');
    field.append(banner);
    root.append(bar, target, field);
    el.append(root);

    const reduced = prefersReducedMotion();
    const synth = createSynth();
    let muted = readStore(MUTE_KEY) === '1';
    const paintMute = () => {
        muteBtn.innerHTML = soundIcon(muted);
        muteBtn.dataset.muted = String(muted);
        muteBtn.setAttribute('aria-label', muted ? 'Unmute sound' : 'Mute sound');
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
        queue: [], last: -1, outcomes: [], moves: [],
        streak: 0, bestStreak: 0, spawned: 0, pace: 0,
        spawnMs: BASE_SPAWN_MS, lifeMs: BASE_LIFE_MS,
        active: new Set(), cleanups: [() => synth.close()], timers: [],
        finished: false, phase: -1, awarded: new Set(),
    });
    const now = () => Math.min(timeLimitMs, Math.round(performance.now() - s.startedAt));
    const phaseAt = (ms) => Math.min(PHASE_COUNT - 1, Math.floor(ms / PHASE_MS));

    let shownStreak = 0;
    const render = () => {
        scoreEl.textContent = String(scoreFor(s.outcomes));
        replay(scorePill, 'bt-pill--bump');
        streakEl.textContent = s.streak >= 2 ? `🔥 ×${s.streak}` : '';
        streakEl.dataset.heat = String(s.streak >= 8 ? 3 : s.streak >= 5 ? 2 : s.streak >= 2 ? 1 : 0);
        if (s.streak > shownStreak && s.streak >= 2) replay(streakEl, 'bt-streak--grow');
        shownStreak = s.streak;
    };

    const paintTarget = (p) => {
        const isNT = targets[p];
        target.className = `bt-target bt-target--${isNT ? 'nt' : 'ot'}`;
        targetTa.textContent = TARGET_LABEL[isNT][0];
        targetEn.textContent = TARGET_LABEL[isNT][1];
        if (p > 0) synth.unlock();
    };
    paintTarget(0);

    const floatPop = (box, text, tone) => {
        const pop = h('div', `bt-pop bt-pop--${tone}`, text);
        field.append(pop);
        const half = pop.offsetWidth / 2 + 8;
        pop.style.left = `${Math.min(Math.max(box.left + box.width / 2, half), field.clientWidth - half)}px`;
        pop.style.top = `${Math.max(box.top, 48)}px`;
        const remove = () => pop.remove();
        pop.addEventListener('animationend', remove);
        setTimeout(remove, 1200);
    };

    const resolve = (card, kind) => {
        if (s.finished || card.resolved) return;
        card.resolved = true;
        clearTimeout(card.expireTimer);
        s.active.delete(card);

        const t = now();
        const fr = field.getBoundingClientRect();
        const br = card.el.getBoundingClientRect();
        const box = { left: br.left - fr.left, top: br.top - fr.top, width: br.width };
        const wantNT = targets[card.p];
        const isTarget = card.book.ot === !wantNT;
        let cls = 'bt-book--out-expire';

        s.moves.push({ n: card.n, p: card.p, s: card.s, t, k: kind });

        if (kind === 't') {
            if (isTarget) {
                const q = phaseAt(t);
                const first = q >= 1 && !s.awarded.has(q);
                if (first) s.awarded.add(q);
                const before = scoreFor(s.outcomes);
                s.outcomes.push({ k: 'c', fast: t - card.s < FAST_MS, first });
                s.streak++;
                s.bestStreak = Math.max(s.bestStreak, s.streak);
                floatPop(box, `+${scoreFor(s.outcomes) - before}`, 'good');
                synth.correct(s.streak);
                cls = 'bt-book--good bt-book--out-expire';
            } else {
                s.outcomes.push({ k: 'w' });
                s.streak = 0;
                floatPop(box, String(WRONG_POINTS), 'bad');
                if (!reduced) replay(field, 'bt-shake');
                synth.wrong();
                cls = 'bt-book--bad bt-book--out-expire';
            }
        } else if (isTarget) {
            s.outcomes.push({ k: 'x' });
            s.streak = 0;
            floatPop(box, String(EXPIRED_POINTS), 'miss');
            synth.missed();
        }

        card.el.classList.add(...cls.split(' '));
        const remove = () => card.el.remove();
        card.el.addEventListener('animationend', remove);
        setTimeout(remove, 700);
        render();
    };

    const inSwitchGap = (ms) => {
        const into = ms % PHASE_MS;
        return ms >= PHASE_MS && (into < SWITCH_GAP_MS || into > PHASE_MS - SWITCH_GAP_MS);
    };

    const spawn = () => {
        const spawnedAt = now();
        if (s.finished || inSwitchGap(spawnedAt)) return;
        const max = field.clientWidth < 480 ? 4 : 6;
        if (s.active.size >= max) return;
        s.next ??= drawBook(rng, s);
        const book = ALL[s.next];

        const node = h('button', 'bt-book');
        node.type = 'button';
        node.append(h('span', 'bt-book-name', book.name));
        node.style.visibility = 'hidden';
        field.append(node);

        const w = node.offsetWidth;
        const hgt = node.offsetHeight;
        const pad = 10;
        const maxX = Math.max(pad, field.clientWidth - w - pad);
        const maxY = Math.max(48, field.clientHeight - hgt - pad);
        const taken = [...field.querySelectorAll('.bt-book')].filter((n) => n !== node).map((n) => ({
            l: n.offsetLeft, t: n.offsetTop, r: n.offsetLeft + n.offsetWidth, b: n.offsetTop + n.offsetHeight,
        }));
        const gap = 8;
        let spot = null;
        for (let i = 0; i < 40 && !spot; i++) {
            const x = pad + Math.random() * (maxX - pad);
            const y = 48 + Math.random() * (maxY - 48);
            const clash = taken.some((r) => x < r.r + gap && x + w + gap > r.l && y < r.b + gap && y + hgt + gap > r.t);
            if (!clash) spot = { x, y };
        }
        if (!spot) {
            node.remove();
            return;
        }
        node.style.left = `${spot.x}px`;
        node.style.top = `${spot.y}px`;
        node.style.visibility = '';
        s.next = null;

        const card = { n: s.spawned++, p: phaseAt(spawnedAt), s: spawnedAt, book, el: node, resolved: false, expireTimer: 0 };
        card.expireTimer = setTimeout(() => resolve(card, 'x'), s.lifeMs);
        s.active.add(card);
        node.addEventListener('pointerdown', (e) => {
            e.preventDefault();
            resolve(card, 't');
        });
    };

    const ramp = () => Math.min(1, (performance.now() - s.startedAt) / RAMP_MS);
    const scheduleSpawns = () => {
        const t = ramp();
        s.lifeMs = Math.round(BASE_LIFE_MS - (BASE_LIFE_MS - MIN_LIFE_MS) * t);
        s.spawnMs = Math.round(BASE_SPAWN_MS - (BASE_SPAWN_MS - MIN_SPAWN_MS) * t);
        s.spawnTimer = setTimeout(() => {
            spawn();
            scheduleSpawns();
        }, s.spawnMs);
    };

    const finish = () => {
        if (s.finished) return;
        s.finished = true;
        clearTimeout(s.spawnTimer);
        clearInterval(s.tickTimer);
        s.active.forEach((c) => clearTimeout(c.expireTimer));
        s.active.clear();

        const score = scoreFor(s.outcomes);
        const durationMs = now();
        const count = (k) => s.outcomes.filter((o) => o.k === k).length;
        const previousBest = Number(readStore(BEST_KEY)) || 0;
        const isBest = score > 0 && score > previousBest;
        if (isBest) writeStore(BEST_KEY, String(score));

        const overlay = h('div', 'bt-overlay');
        const card = h('div', 'bt-result');
        const pointsEl = h('div', 'bt-result-points', reduced ? String(score) : '0');
        card.append(h('h2', 'bt-result-title', "Time's up!"), pointsEl);
        if (isBest) card.append(h('div', 'bt-result-best', '★ New personal best!'));
        const dl = h('dl', 'bt-result-list');
        for (const [label, value] of [['Correct', count('c')], ['Wrong', count('w')], ['Missed', count('x')], ['Best streak', s.bestStreak]]) {
            dl.append(h('dt', '', label), h('dd', '', String(value)));
        }
        const slot = h('div', 'bt-result-slot');
        slot.dataset.resultSlot = '';
        const closeBtn = h('button', 'bt-result-close', 'Close');
        closeBtn.type = 'button';
        closeBtn.addEventListener('click', () => overlay.remove());
        slot.append(closeBtn);
        card.append(dl, slot);
        overlay.append(card);
        root.append(overlay);

        if (!muted) synth.finish();
        if (!reduced) {
            const t0 = performance.now();
            let raf = 0;
            const step = (t) => {
                const k = Math.min(1, (t - t0) / 900);
                pointsEl.textContent = String(Math.round(score * (1 - (1 - k) ** 3)));
                if (k < 1) raf = requestAnimationFrame(step);
            };
            raf = requestAnimationFrame(step);
            s.cleanups.push(() => cancelAnimationFrame(raf));
            if (isBest) s.cleanups.push(confetti());
        }
        ctx.onFinish?.({ score, durationMs, moves: s.moves });
    };

    render();
    scheduleSpawns();
    s.tickTimer = setInterval(() => {
        const elapsed = now();
        const left = timeLimitMs - elapsed;
        timerEl.textContent = clock(left);
        timerPill.classList.toggle('bt-pill--low', left <= 10000);

        const p = phaseAt(elapsed);
        if (p !== s.phase) {
            s.phase = p;
            if (p > 0) paintTarget(p);
        }
        const phaseLeft = Math.min(1, Math.max(0, ((p + 1) * PHASE_MS - elapsed) / PHASE_MS));
        targetBar.style.transform = `scaleX(${phaseLeft})`;
        target.classList.toggle('bt-target--warn', phaseLeft * PHASE_MS <= 3000);

        const pace = Math.min(PACE_STEPS - 1, Math.floor(ramp() * PACE_STEPS));
        if (pace > s.pace) {
            s.pace = pace;
            field.dataset.pace = String(pace);
            banner.replaceChildren(h('span', 'bt-banner-ta', 'வேகம்!'), h('span', 'bt-banner-en', 'Faster!'));
            replay(banner, 'bt-banner--show');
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
