// Name Search — game module for the Viviliam Games loader.
// Contract: init(el, ctx) / destroy(); ctx = {seed, layoutSeed?, mode, config, onFinish}.
// seed picks the round's names; layoutSeed re-places them per attempt.
// The names are hidden: the player finds them in the grid, and may ask for hints.
import names from './names.json';
import foundSoundUrl from './sounds/found.mp3';
import finishSoundUrl from './sounds/finish.mp3';
import { hintIcon, soundIcon } from '../icons.js';
import './name-search.css';
import { generate, lineCells, SPECIALS } from './generator.js';

const COLORS = [
    '255,255,0', '0,255,0', '255,0,0', '0,255,255', '255,165,0',
    '255,20,147', '147,112,219', '64,224,208', '255,127,80', '135,206,235',
];
const DRAG_COLOR = 'rgba(76,175,80,0.5)';
const MUTE_KEY = 'vgames.name-search.muted';

/** Names found before hints may reveal JESUS or CHRIST. Keep in step with NameSearchVerifier. */
export const SPECIAL_HINT_UNLOCK = 10;
const HINT_MS = 3000;
const SPECIAL_POINTS = 100;
const HINT_COST = 50;

let state = null;

const randomSeed = () => Array.from(crypto.getRandomValues(new Uint8Array(8)), (b) => b.toString(16).padStart(2, '0')).join('');
const pad = (n) => String(n).padStart(2, '0');
const clock = (ms) => {
    const s = Math.max(0, Math.ceil(ms / 1000));
    return `${pad(Math.floor(s / 60))}:${pad(s % 60)}`;
};
const isSpecial = (word) => SPECIALS.includes(word);

function h(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
}

/** The scoring in the player's words, shown before and during a game. */
export const rules = [
    `Longer names score more. JESUS and CHRIST are worth ${SPECIAL_POINTS}.`,
    'Find them all, and every second left is a bonus point.',
    `One free hint, then ${HINT_COST} points each.`,
];

const wordPoints = (word) => (isSpecial(word) ? SPECIAL_POINTS : word.length * 10);

/**
 * Mirrors NameSearchVerifier::points() in PHP: keep both in step or genuine scores get flagged.
 * 10 per letter, but JESUS and CHRIST are 100 each. Finding every name adds 1 per whole second
 * left. The first distinct hint is free, each further one costs 50. Never below zero.
 *
 * @param {{w: string, t: number}[]} finds in order
 */
export function scoreFor(finds, distinctHints, completed, timeLimitMs) {
    let names = 0;
    let specials = 0;
    for (const { w } of finds) {
        if (isSpecial(w)) specials += wordPoints(w);
        else names += wordPoints(w);
    }
    const last = finds.length > 0 ? finds[finds.length - 1].t : 0;
    const timeBonus = completed && finds.length > 0 ? Math.max(0, Math.floor((timeLimitMs - last) / 1000)) : 0;
    const hintCost = Math.max(0, distinctHints - 1) * HINT_COST;
    return { names, specials, timeBonus, hintCost, total: Math.max(0, names + specials + timeBonus - hintCost) };
}

export function init(el, ctx) {
    destroy();

    const seed = ctx.seed || randomSeed();
    // Live play gets the layout seed from the server (so it can verify); practice shuffles locally.
    const puzzle = generate(names, seed, ctx.layoutSeed || randomSeed());
    const timeLimitMs = (Number(ctx.config?.time_limit) || 300) * 1000;
    const playable = new Map(puzzle.placed.map((p) => [p.word, p]));

    const s = (state = {
        el, ctx, puzzle, playable,
        found: new Set(), finds: [], hinted: new Set(), moves: [], lines: [],
        startedAt: performance.now(), finished: false,
        cleanups: [], timer: null, hintTimer: null, confetti: null,
        muted: localStorage.getItem(MUTE_KEY) === '1',
        sounds: { found: new Audio(foundSoundUrl), finish: new Audio(finishSoundUrl) },
        drag: null,
    });

    const on = (target, type, fn, opts) => {
        target.addEventListener(type, fn, opts);
        s.cleanups.push(() => target.removeEventListener(type, fn, opts));
    };
    const now = () => Math.min(timeLimitMs, Math.round(performance.now() - s.startedAt));

    // ---- DOM ----
    el.replaceChildren();
    const root = h('div', 'ns-root');
    el.appendChild(root);

    const bar = h('div', 'ns-bar');
    const count = h('span', 'ns-count');
    const clockWrap = h('span', 'ns-clock');
    const timer = h('span', 'ns-timer', clock(timeLimitMs));
    clockWrap.append(timer);
    const tools = h('span', 'ns-tools');
    const hintBtn = h('button', 'ns-hint');
    hintBtn.innerHTML = `${hintIcon()}<span></span>`;
    hintBtn.type = 'button';
    const renderHint = () => {
        hintBtn.lastElementChild.textContent = s.hinted.size === 0 ? 'Hint (free)' : `Hint (−${HINT_COST})`;
    };
    renderHint();
    const mute = h('button', 'ns-mute');
    mute.type = 'button';
    tools.append(hintBtn, mute);
    bar.append(count, clockWrap, tools);

    const grid = h('div', 'ns-grid');
    grid.style.gridTemplateColumns = `repeat(${puzzle.size}, var(--ns-cell))`;
    const cells = puzzle.grid.map((row, r) => row.map((letter, c) => {
        const cell = h('div', 'ns-cell', letter);
        cell.dataset.r = r;
        cell.dataset.c = c;
        grid.appendChild(cell);
        return cell;
    }));
    const dragLine = h('div', 'ns-line');
    dragLine.style.background = DRAG_COLOR;
    dragLine.hidden = true;
    grid.appendChild(dragLine);

    const note = h('div', 'ns-note');
    note.hidden = true;

    // One slot per hidden name, longest first; a slot shows the name once found.
    const list = h('div', 'ns-words');
    const slots = new Map();
    for (const { word } of puzzle.placed) {
        const item = h('span', 'ns-word', '•'.repeat(word.length));
        if (isSpecial(word)) item.classList.add('ns-word--special');
        list.appendChild(item);
        slots.set(word, item);
    }

    const message = h('div', 'ns-message');

    // The game-over card pops up over the grid.
    const board = h('div', 'ns-board');
    const overlay = h('div', 'ns-overlay');
    overlay.hidden = true;
    board.append(grid, overlay);

    const help = h('ul', 'ns-rules');
    for (const rule of rules) help.appendChild(h('li', '', rule));

    root.append(bar, board,note, h('div', 'ns-fade'), list, h('div', 'ns-fade'), help);
    s.root = root;

    const renderCount = () => { count.textContent = `${s.found.size} / ${playable.size}`; };
    const renderMute = () => {
        mute.innerHTML = soundIcon(s.muted);
        mute.dataset.muted = String(s.muted);
        mute.title = mute.ariaLabel = s.muted ? 'Unmute' : 'Mute';
    };
    renderCount();
    renderMute();
    on(mute, 'click', () => {
        s.muted = !s.muted;
        localStorage.setItem(MUTE_KEY, s.muted ? '1' : '0');
        renderMute();
    });

    let noteTimer = null;
    const showNote = (text) => {
        note.textContent = text;
        note.hidden = false;
        clearTimeout(noteTimer);
        noteTimer = setTimeout(() => { note.hidden = true; }, HINT_MS);
    };
    s.cleanups.push(() => clearTimeout(noteTimer));

    // ---- Layout ----
    let cellSize = 0;
    const placeLine = (line, r1, c1, r2, c2) => {
        const x1 = c1 * cellSize + cellSize / 2;
        const y1 = r1 * cellSize + cellSize / 2;
        const x2 = c2 * cellSize + cellSize / 2;
        const y2 = r2 * cellSize + cellSize / 2;
        const thick = cellSize * 0.6;
        const ext = thick / 2;
        const angle = Math.atan2(y2 - y1, x2 - x1);
        const length = Math.hypot(x2 - x1, y2 - y1) + ext * 2;
        Object.assign(line.style, {
            left: `${x1 - ext * Math.cos(angle)}px`,
            top: `${y1 - ext * Math.sin(angle) - thick / 2}px`,
            width: `${length}px`,
            height: `${thick}px`,
            transform: `rotate(${angle}rad)`,
        });
    };
    const layout = () => {
        const available = Math.min(500, root.clientWidth || el.clientWidth || window.innerWidth - 10);
        cellSize = Math.floor((available - 8) / puzzle.size);
        root.style.setProperty('--ns-cell', `${cellSize}px`);
        root.style.setProperty('--ns-font', `${Math.round(cellSize * 0.42) - 2}px`);
        for (const { line, c } of s.lines) placeLine(line, ...c);
    };
    layout();
    on(window, 'resize', layout);

    // ---- Hints ----
    const clearHint = () => {
        clearTimeout(s.hintTimer);
        s.hintTimer = null;
        root.querySelectorAll('.ns-cell--hint').forEach((n) => n.classList.remove('ns-cell--hint'));
    };
    s.cleanups.push(clearHint);

    /** Below the unlock, only ordinary names; from it, the specials first. */
    const hintTarget = () => {
        const unfound = puzzle.placed.map((p) => p.word).filter((w) => !s.found.has(w));
        if (s.found.size >= SPECIAL_HINT_UNLOCK) {
            return unfound.find(isSpecial) ?? unfound[0] ?? null;
        }
        return unfound.find((w) => !isSpecial(w)) ?? null;
    };

    on(hintBtn, 'click', () => {
        if (s.finished) return;
        const word = hintTarget();
        if (!word) {
            showNote(`Hints for JESUS and CHRIST unlock after ${SPECIAL_HINT_UNLOCK} names are found.`);
            return;
        }
        if (!s.hinted.has(word)) {
            s.hinted.add(word);
            s.moves.push({ h: word, t: now() });
            const [h1, k1, h2, k2] = playable.get(word).cells;
            if (s.hinted.size > 1) showGain(-HINT_COST, h1, k1, h2, k2);
            else showGain('Free', h1, k1, h2, k2);
            renderHint();
        }
        clearHint();
        const [r1, c1, r2, c2] = playable.get(word).cells;
        for (const [r, c] of lineCells(r1, c1, r2, c2)) cells[r][c].classList.add('ns-cell--hint');
        s.hintTimer = setTimeout(clearHint, HINT_MS);
    });

    // ---- Selection ----
    const cellAt = (x, y) => {
        const node = document.elementFromPoint(x, y);
        return node?.classList.contains('ns-cell') && grid.contains(node) ? node : null;
    };
    const coords = (cell) => [Number(cell.dataset.r), Number(cell.dataset.c)];

    /** Floats the points just earned (or a label such as 'Free') over the middle of the found name. */
    const showGain = (points, r1, c1, r2, c2) => {
        const text = typeof points === 'string' ? points : points < 0 ? `−${-points}` : `+${points}`;
        const gain = h('div', points < 0 ? 'ns-gain ns-gain--loss' : 'ns-gain', text);
        gain.style.left = `${((c1 + c2 + 1) / 2) * cellSize}px`;
        gain.style.top = `${((r1 + r2 + 1) / 2) * cellSize}px`;
        grid.appendChild(gain);
        const timeout = setTimeout(() => gain.remove(), 1200);
        s.cleanups.push(() => clearTimeout(timeout));
    };

    const tryWord = (r1, c1, r2, c2) => {
        const path = lineCells(r1, c1, r2, c2);
        if (!path) return false;
        const word = path.map(([r, c]) => puzzle.grid[r][c]).join('');
        if (!playable.has(word) || s.found.has(word)) return false;

        const t = now();
        s.found.add(word);
        s.finds.push({ w: word, t });
        s.moves.push({ w: word, c: [r1, c1, r2, c2], t });
        const line = h('div', 'ns-line');
        line.style.background = `rgba(${COLORS[(s.found.size - 1) % COLORS.length]},0.5)`;
        grid.appendChild(line);
        s.lines.push({ line, c: [r1, c1, r2, c2] });
        placeLine(line, r1, c1, r2, c2);
        const slot = slots.get(word);
        slot.textContent = word;
        slot.classList.add('ns-word--found');
        renderCount();
        showGain(wordPoints(word), r1, c1, r2, c2);
        if (cells[r1][c1].classList.contains('ns-cell--hint')) clearHint();

        if (s.found.size === playable.size) {
            finish(true);
        } else {
            play('found');
        }
        return true;
    };

    on(grid, 'pointerdown', (e) => {
        if (s.finished || !e.isPrimary) return;
        const cell = cellAt(e.clientX, e.clientY);
        if (!cell) return;
        e.preventDefault();
        const [r, c] = coords(cell);
        s.drag = { r1: r, c1: c, r2: r, c2: c, id: e.pointerId };
        dragLine.hidden = false;
        placeLine(dragLine, r, c, r, c);
    });
    on(window, 'pointermove', (e) => {
        const d = s.drag;
        if (!d || e.pointerId !== d.id) return;
        e.preventDefault();
        const cell = cellAt(e.clientX, e.clientY);
        if (!cell) return;
        const [r, c] = coords(cell);
        if (!lineCells(d.r1, d.c1, r, c)) return;
        d.r2 = r;
        d.c2 = c;
        placeLine(dragLine, d.r1, d.c1, r, c);
    }, { passive: false });
    const endDrag = (e) => {
        const d = s.drag;
        if (!d || e.pointerId !== d.id) return;
        s.drag = null;
        dragLine.hidden = true;
        if (!s.finished) tryWord(d.r1, d.c1, d.r2, d.c2);
    };
    on(window, 'pointerup', endDrag);
    on(window, 'pointercancel', endDrag);

    // ---- Timer & finish ----
    const tick = () => {
        const elapsed = performance.now() - s.startedAt;
        const left = timeLimitMs - elapsed;
        timer.textContent = clock(left);
        timer.classList.toggle('ns-timer--low', left <= 60000);
        if (left <= 0) finish(false);
    };
    s.timer = setInterval(tick, 250);

    function play(name) {
        if (s.muted) return;
        const audio = s.sounds[name];
        audio.currentTime = 0;
        audio.play().catch(() => {});
    }

    function finish(completed) {
        if (s.finished) return;
        s.finished = true;
        clearInterval(s.timer);
        clearHint();
        s.drag = null;
        dragLine.hidden = true;
        hintBtn.disabled = true;
        root.classList.add('ns-root--done');
        const durationMs = now();
        const score = scoreFor(s.finds, s.hinted.size, completed, timeLimitMs);
        const points = score.total;
        timer.textContent = clock(completed ? durationMs : 0);

        // Reveal the names that were missed.
        for (const [word, slot] of slots) {
            if (!s.found.has(word)) {
                slot.textContent = word;
                slot.classList.add('ns-word--missed');
            }
        }

        const close = h('button', 'ns-close', '✕');
        close.type = 'button';
        close.setAttribute('aria-label', 'Close');
        // Closing leaves the card below the game, so the grid can be looked at.
        close.addEventListener('click', () => {
            overlay.hidden = true;
            close.remove();
            root.appendChild(message);
        });
        // app.js adds the save status and the Play Again button here.
        const result = h('div');
        result.dataset.resultSlot = '';

        message.replaceChildren(close);
        message.appendChild(h('p', 'ns-message__title', completed ? 'Well done! All names found 🎉' : "Time's up! Game Over!!"));
        message.appendChild(h('p', 'ns-message__points', `${points.toLocaleString()} points`));
        const breakdown = h('dl', 'ns-breakdown');
        for (const [label, value] of [
            ['Names', score.names],
            ['JESUS and CHRIST', score.specials],
            ['Time bonus', score.timeBonus],
            ['Hints', -score.hintCost],
        ]) {
            breakdown.append(h('dt', '', label), h('dd', '', value.toLocaleString()));
        }
        message.appendChild(breakdown);
        message.appendChild(result);
        overlay.appendChild(message);

        // A short pause, so the last find is seen first.
        const popup = setTimeout(() => {
            overlay.hidden = false;
            board.scrollIntoView({ block: 'nearest' });
        }, 1000);
        s.cleanups.push(() => clearTimeout(popup));

        if (completed) {
            play('finish');
            startConfetti();
        }

        ctx.onFinish?.({ score: points, durationMs, moves: s.moves });
    }
}

function startConfetti() {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    const canvas = h('canvas', 'ns-confetti');
    document.body.appendChild(canvas);
    const g = canvas.getContext('2d');
    const parts = [];
    const end = performance.now() + 7000;
    const palette = ['#26ccff', '#a25afd', '#ff5e7e', '#88ff5a', '#fcff42', '#ffa62d', '#ff36ff'];
    let frame;

    const resize = () => {
        canvas.width = window.innerWidth;
        canvas.height = window.innerHeight;
    };
    resize();

    const spawn = (fromLeft) => {
        const angle = (fromLeft ? -60 : -120) * (Math.PI / 180) + (Math.random() - 0.5) * 0.9;
        const speed = 8 + Math.random() * 8;
        parts.push({
            x: fromLeft ? 0 : canvas.width,
            y: canvas.height * 0.7,
            vx: Math.cos(angle) * speed,
            vy: Math.sin(angle) * speed,
            size: 5 + Math.random() * 5,
            color: palette[Math.floor(Math.random() * palette.length)],
            spin: Math.random() * Math.PI,
            life: 200,
        });
    };

    const step = (now) => {
        if (now < end) {
            spawn(true);
            spawn(false);
        }
        g.clearRect(0, 0, canvas.width, canvas.height);
        for (let i = parts.length - 1; i >= 0; i--) {
            const p = parts[i];
            p.vy += 0.25;
            p.vx *= 0.99;
            p.x += p.vx;
            p.y += p.vy;
            p.spin += 0.2;
            if (--p.life <= 0 || p.y > canvas.height + 20) {
                parts.splice(i, 1);
                continue;
            }
            g.fillStyle = p.color;
            g.fillRect(p.x, p.y, p.size, p.size * Math.abs(Math.cos(p.spin)));
        }
        if (now < end || parts.length) {
            frame = requestAnimationFrame(step);
        } else {
            stop();
        }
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
