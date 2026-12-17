import foundSoundUrl from '../name-search/sounds/found.mp3';
import finishSoundUrl from '../name-search/sounds/finish.mp3';
import { soundIcon } from '../icons.js';
import { createRng } from '../word-search/generator.js';
import cardSet from './sets/disciples/set.json';
import './flip-and-pair.css';

/** Swap the folder name (and the import above) to play with another image set. */
const SET_ID = cardSet.id;
const images = import.meta.glob('./sets/*/*.webp', { eager: true, query: '?url', import: 'default' });
const imageUrl = (file) => images[`./sets/${SET_ID}/${file}`];

const PAIR_COUNT = cardSet.pairs.length;
const COLS = 4;
const GOLDEN_BASE = 100;
const GOLDEN_SPEED_MAX = 100;
const GOLDEN_SPEED_DECAY = 8;
const GOLDEN_STREAK_STEP = 25;
const URGENT_MS = 30000;
const MUTE_KEY = 'vgames.flip-and-pair.muted';
const LOCK_MATCH_MS = 400;
const LOCK_MISS_MS = 950;
/** Deal animation (about 1 s) plus 3 s with every tile face up. Keep in step with FlipAndPairVerifier::PREVIEW_MS. */
const PREVIEW_MS = 4000;

export const rules = [
    'All tiles are shown for 3 seconds at the start: memorise them.',
    'Flip two cards at a time to find the matching pairs.',
    'One hidden pair is golden: it pays 125 to 412 points, more on a long streak and with fewer attempts.',
];

let state = null;

const randomSeed = () => Array.from(crypto.getRandomValues(new Uint8Array(8)), (b) => b.toString(16).padStart(2, '0')).join('');
const pad = (n) => String(n).padStart(2, '0');
const clock = (ms) => {
    const s = Math.max(0, Math.ceil(ms / 1000));
    return `${pad(Math.floor(s / 60))}:${pad(s % 60)}`;
};

function h(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
}

/** Card ids in board order: every pair twice, shuffled. Mirrored by FlipAndPairVerifier::deck(). */
export function buildDeck(layoutSeed) {
    const deck = [];
    for (let id = 0; id < PAIR_COUNT; id++) deck.push(id, id);
    const rng = createRng(`${layoutSeed}:deck`);
    for (let i = 0; i < deck.length; i++) {
        const j = i + rng.int(deck.length - i);
        [deck[i], deck[j]] = [deck[j], deck[i]];
    }
    return deck;
}

/** The pair id that earns the golden bonus. Mirrored by FlipAndPairVerifier::goldenPair(). */
export function goldenPairFor(layoutSeed) {
    return createRng(`${layoutSeed}:gold`).int(PAIR_COUNT);
}

/**
 * Golden pair bonus: base, plus a speed part that shrinks with the move number, plus a step per streak match.
 * Mirrored by FlipAndPairVerifier::goldenBonus().
 */
export function goldenBonusFor(moveNumber, streak) {
    const speed = Math.max(0, GOLDEN_SPEED_MAX - GOLDEN_SPEED_DECAY * (moveNumber - 1));
    return GOLDEN_BASE + speed + GOLDEN_STREAK_STEP * streak;
}

/** Score parts. Mirrored by FlipAndPairVerifier::breakdown(). */
export function breakdownFor({ pairs, comboBonus, misses, goldenBonus, finishMs, limitMs }) {
    const complete = pairs === PAIR_COUNT;
    return {
        pairs: pairs * 100,
        combo: comboBonus,
        time: complete ? Math.floor(Math.max(0, limitMs - finishMs) / 1000) * 2 : 0,
        accuracy: complete ? Math.max(0, 20 - misses) * 10 : 0,
        golden: goldenBonus,
    };
}

export function scoreFor(input) {
    const b = breakdownFor(input);
    return Math.max(0, b.pairs + b.combo + b.time + b.accuracy + b.golden);
}

export function init(el, ctx) {
    destroy();

    const seed = ctx.seed || randomSeed();
    const layoutSeed = ctx.mode === 'practice' ? randomSeed() : ctx.layoutSeed || seed;
    const timeLimitMs = (Number(ctx.config?.time_limit) || 300) * 1000;
    const deck = buildDeck(layoutSeed);
    const goldenId = goldenPairFor(layoutSeed);

    const s = (state = {
        el, ctx, deck, pairs: 0, comboBonus: 0, streak: 0, misses: 0, goldenFound: false, goldenBonus: 0,
        open: [], matched: new Set(), locked: true, moves: [],
        startedAt: performance.now(), finished: false, cleanups: [], timer: null, confetti: null,
        muted: localStorage.getItem(MUTE_KEY) === '1',
        sounds: { found: new Audio(foundSoundUrl), finish: new Audio(finishSoundUrl) },
    });

    const on = (target, type, fn, opts) => {
        target.addEventListener(type, fn, opts);
        s.cleanups.push(() => target.removeEventListener(type, fn, opts));
    };
    const later = (fn, ms) => {
        const id = setTimeout(fn, ms);
        s.cleanups.push(() => clearTimeout(id));
    };
    const now = () => Math.min(timeLimitMs, Math.round(performance.now() - s.startedAt));
    const play = (name) => {
        if (s.muted) return;
        const audio = s.sounds[name];
        audio.currentTime = 0;
        audio.play().catch(() => {});
    };

    el.replaceChildren();
    const root = h('div', 'fp-root');
    el.appendChild(root);
    s.root = root;

    const bar = h('div', 'fp-bar');
    const count = h('span', 'fp-count', `0/${PAIR_COUNT}`);
    const timerWrap = h('div');
    const timer = h('span', 'fp-timer', clock(timeLimitMs));
    const streakBadge = h('span', 'fp-streak');
    streakBadge.hidden = true;
    timerWrap.append(timer, streakBadge);
    const tools = h('span', 'fp-tools');
    const mute = h('button', 'fp-mute');
    mute.type = 'button';
    tools.appendChild(mute);
    bar.append(count, timerWrap, tools);

    const board = h('div', 'fp-board');
    const grid = h('div', 'fp-grid');
    grid.style.setProperty('--cols', COLS);
    const overlay = h('div', 'fp-overlay');
    overlay.hidden = true;
    board.append(grid, overlay);
    const note = h('p', 'fp-note');
    root.append(bar, note, board);

    const renderMute = () => {
        mute.innerHTML = soundIcon(s.muted);
        mute.dataset.muted = String(s.muted);
        mute.title = mute.ariaLabel = s.muted ? 'Unmute' : 'Mute';
    };
    renderMute();
    on(mute, 'click', () => {
        s.muted = !s.muted;
        localStorage.setItem(MUTE_KEY, s.muted ? '1' : '0');
        renderMute();
    });

    const cards = deck.map((id, index) => {
        const card = h('button', 'fp-card fp-card--flipped');
        card.type = 'button';
        card.dataset.index = String(index);
        card.ariaLabel = 'Card';
        const inner = h('div', 'fp-inner');
        const back = h('div', 'fp-face fp-back');
        const front = h('div', 'fp-face fp-front');
        const img = h('img', 'fp-img');
        img.src = imageUrl(cardSet.pairs[id].image);
        img.alt = cardSet.pairs[id].name;
        img.draggable = false;
        front.appendChild(img);
        inner.append(back, front);
        card.appendChild(inner);
        card.style.setProperty('--delay', `${index * 25}ms`);
        grid.appendChild(card);
        return card;
    });

    const buzz = (pattern) => {
        if (!s.muted) navigator.vibrate?.(pattern);
    };

    const showPill = (card, text, golden) => {
        const pill = h('span', golden ? 'fp-gain fp-gain--gold' : 'fp-gain', text);
        pill.style.left = `${card.offsetLeft + card.offsetWidth / 2}px`;
        pill.style.top = `${card.offsetTop + card.offsetHeight / 2}px`;
        grid.appendChild(pill);
        later(() => pill.remove(), 1200);
    };

    const tick = () => {
        const left = timeLimitMs - (performance.now() - s.startedAt);
        timer.textContent = clock(left);
        timer.classList.toggle('fp-timer--low', left <= URGENT_MS && left > 0);
        if (left <= 0) finish(false);
    };
    // The clock only starts once the tiles are turned face down.
    note.textContent = 'Memorise the tiles!';
    later(() => {
        cards.forEach((card) => card.classList.remove('fp-card--flipped'));
        note.textContent = '';
        s.locked = false;
        s.startedAt = performance.now();
        s.timer = setInterval(tick, 250);
    }, PREVIEW_MS);

    const unlockAfter = (ms) => {
        s.locked = true;
        later(() => { s.locked = false; }, ms);
    };

    on(grid, 'click', (event) => {
        const card = event.target.closest('.fp-card');
        if (!card || s.finished || s.locked) return;
        const index = Number(card.dataset.index);
        if (s.matched.has(index) || s.open.includes(index)) return;

        card.classList.add('fp-card--flipped');

        s.open.push(index);
        if (s.open.length < 2) return;

        const [a, b] = s.open;
        s.open = [];
        s.moves.push({ t: now(), c: [a, b] });

        if (deck[a] === deck[b]) {
            s.matched.add(a).add(b);
            s.pairs += 1;
            s.streak += 1;
            s.comboBonus += 25 * (s.streak - 1);
            const golden = deck[a] === goldenId;
            if (golden) {
                s.goldenFound = true;
                s.goldenBonus = goldenBonusFor(s.moves.length, s.streak);
            }
            [cards[a], cards[b]].forEach((c) => c.classList.add('fp-card--matched', ...(golden ? ['fp-card--golden'] : [])));
            count.textContent = `${s.pairs}/${PAIR_COUNT}`;
            const pair = cardSet.pairs[deck[a]];
            showPill(cards[b], golden ? `${pair.name} +${s.goldenBonus}` : pair.name, golden);
            note.textContent = golden ? `★ Golden pair! ${pair.name}: ${pair.fact}` : `${pair.name}: ${pair.fact}`;
            note.classList.toggle('fp-note--gold', golden);
            streakBadge.hidden = s.streak < 2;
            streakBadge.textContent = `🔥 x${s.streak} streak`;
            buzz(golden ? [60, 40, 60, 40, 120] : 40);
            play('found');
            if (s.pairs === PAIR_COUNT) {
                finish(true);
            } else {
                unlockAfter(LOCK_MATCH_MS);
            }
        } else {
            s.misses += 1;
            s.streak = 0;
            streakBadge.hidden = true;
            buzz([30, 50, 30]);
            [cards[a], cards[b]].forEach((c) => c.classList.add('fp-card--miss'));
            unlockAfter(LOCK_MISS_MS);
            later(() => {
                [cards[a], cards[b]].forEach((c) => c.classList.remove('fp-card--flipped', 'fp-card--miss'));
            }, LOCK_MISS_MS - 150);
        }
    });

    function finish(completed) {
        if (s.finished) return;
        s.finished = true;
        clearInterval(s.timer);
        root.classList.add('fp-root--done');

        const durationMs = now();
        const input = {
            pairs: s.pairs, comboBonus: s.comboBonus, misses: s.misses,
            goldenBonus: s.goldenBonus, finishMs: durationMs, limitMs: timeLimitMs,
        };
        const parts = breakdownFor(input);
        const points = scoreFor(input);
        timer.textContent = clock(completed ? durationMs : 0);

        const message = h('div', 'fp-message');
        const close = h('button', 'fp-close', '✕');
        close.type = 'button';
        close.ariaLabel = 'Close';
        on(close, 'click', () => {
            overlay.hidden = true;
            close.remove();
            root.appendChild(message);
        });

        const list = h('dl', 'fp-breakdown');
        const rows = [
            [`Pairs (${s.pairs}/${PAIR_COUNT})`, parts.pairs],
            ['Combo bonus', parts.combo],
            ['Time bonus', parts.time],
            [`Accuracy (${s.misses} misses)`, parts.accuracy],
            ['★ Golden pair', parts.golden],
        ];
        rows.forEach(([label, value]) => {
            if (value === 0 && label !== `Pairs (${s.pairs}/${PAIR_COUNT})`) return;
            list.append(h('dt', '', label), h('dd', '', value.toLocaleString()));
        });

        const result = h('div');
        result.dataset.resultSlot = '';
        message.replaceChildren(
            close,
            h('p', 'fp-message__title', completed ? '🎉 Well done 🎉' : "Time's up! Game Over!!"),
            h('p', 'fp-message__points', points.toLocaleString()),
            list,
            result,
        );
        overlay.appendChild(message);

        later(() => {
            overlay.hidden = false;
            board.scrollIntoView({ block: 'nearest' });
        }, 1000);

        if (completed) {
            play('finish');
            startConfetti();
        }

        ctx.onFinish?.({ score: points, durationMs, moves: s.moves });
    }
}

function startConfetti() {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    const canvas = h('canvas', 'fp-confetti');
    document.body.appendChild(canvas);
    const g = canvas.getContext('2d');
    const parts = [];
    const end = performance.now() + 7000;
    const palette = ['#26ccff', '#a25afd', '#ff5e7e', '#88ff5a', '#fcff42', '#ffa62d', '#ff36ff'];
    let frame;
    const resize = () => { canvas.width = window.innerWidth; canvas.height = window.innerHeight; };
    resize();
    const spawn = (fromLeft) => {
        const angle = (fromLeft ? -60 : -120) * (Math.PI / 180) + (Math.random() - 0.5) * 0.9;
        const speed = 8 + Math.random() * 8;
        parts.push({ x: fromLeft ? 0 : canvas.width, y: canvas.height * 0.7,
            vx: Math.cos(angle) * speed, vy: Math.sin(angle) * speed,
            size: 5 + Math.random() * 5,
            color: palette[Math.floor(Math.random() * palette.length)],
            spin: Math.random() * Math.PI, life: 200 });
    };
    const step = (now) => {
        if (now < end) { spawn(true); spawn(false); }
        g.clearRect(0, 0, canvas.width, canvas.height);
        for (let i = parts.length - 1; i >= 0; i--) {
            const p = parts[i];
            p.vy += 0.25; p.vx *= 0.99; p.x += p.vx; p.y += p.vy; p.spin += 0.2;
            if (--p.life <= 0 || p.y > canvas.height + 20) { parts.splice(i, 1); continue; }
            g.fillStyle = p.color;
            g.fillRect(p.x, p.y, p.size, p.size * Math.abs(Math.cos(p.spin)));
        }
        if (now < end || parts.length) { frame = requestAnimationFrame(step); } else { stop(); }
    };
    const stop = () => {
        cancelAnimationFrame(frame);
        window.removeEventListener('resize', resize);
        canvas.remove();
        if (state?.confetti === stop) state.confetti = null;
    };
    window.addEventListener('resize', resize);
    frame = requestAnimationFrame(step);
    if (state) state.confetti = stop;
}

export function destroy() {
    if (!state) return;
    clearInterval(state.timer);
    state.cleanups.forEach((fn) => fn());
    state.confetti?.();
    Object.values(state.sounds).forEach((a) => a.pause());
    state.root?.remove();
    state = null;
}
