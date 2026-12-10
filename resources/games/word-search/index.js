// Word Search — game module for the Viviliam Games loader.
// Contract: init(el, ctx) / destroy(); ctx = {seed, layoutSeed?, puzzleId?, mode, config, onFinish}.
// puzzleId is the round's puzzle (without it the seed picks one); layoutSeed shuffles the grid per attempt.
import puzzles from './puzzles.json';
import foundSoundUrl from './sounds/found.mp3';
import finishSoundUrl from './sounds/finish.mp3';
import { soundIcon } from '../icons.js';
import './word-search.css';
import { generate, puzzlePool, lineCells } from './generator.js';

const COLORS = [
    '255,255,0', '0,255,0', '255,0,0', '0,255,255', '255,165,0',
    '255,20,147', '147,112,219', '64,224,208', '255,127,80', '135,206,235',
];
const DRAG_COLOR = 'rgba(76,175,80,0.5)';
const MUTE_KEY = 'vgames.word-search.muted';

let state = null;

const randomSeed = () => Array.from(crypto.getRandomValues(new Uint8Array(8)), (b) => b.toString(16).padStart(2, '0')).join('');
const pad = (n) => String(n).padStart(2, '0');
const clock = (ms) => {
    const s = Math.max(0, Math.ceil(ms / 1000));
    return `${pad(Math.floor(s / 60))}:${pad(s % 60)}`;
};
const display = (word) => word.replace(/\|/g, '');

function h(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
}

/**
 * Speed scoring (docs/word-search/scoring-proposal.md, option A). Mirrors
 * WordSearchVerifier::points() in PHP: keep both in step or genuine scores get flagged.
 * 50 per word; per word 50 − 2 × seconds since the previous find (never below 0);
 * if every word was found, half the seconds left when the last one was found.
 */
export function scoreFor(moves, timeLimitMs, total) {
    let points = 0;
    let prev = 0;
    for (const { t } of moves) {
        points += 50 + Math.max(0, 50 - Math.floor((t - prev) / 500));
        prev = t;
    }
    if (moves.length > 0 && moves.length === total) {
        points += Math.floor(Math.max(0, timeLimitMs - prev) / 2000);
    }
    return points;
}

export function init(el, ctx) {
    destroy();

    const pool = puzzlePool(puzzles, ctx.mode);
    if (pool.length === 0) {
        const message = document.createElement('p');
        message.className = 'py-12 text-center text-slate-600';
        message.textContent = 'There are no practice puzzles yet. Please check back soon.';
        el.replaceChildren(message);
        return;
    }

    const seed = ctx.seed || randomSeed();
    // Live play gets the layout seed from the server (so it can verify); practice shuffles locally.
    // The round's own puzzle, even if it has since been moved to PRACTICE.
    const chosen = ctx.puzzleId ? puzzles.find((p) => p.id === ctx.puzzleId) : undefined;
    const puzzle = generate(pool, seed, ctx.layoutSeed || randomSeed(), chosen);
    const timeLimitMs = (Number(ctx.config?.time_limit) || 300) * 1000;
    const playable = new Map(puzzle.placed.map((p) => [p.word, p]));

    const s = (state = {
        el, ctx, puzzle, playable,
        found: new Set(), moves: [], lines: [],
        startedAt: performance.now(), finished: false,
        cleanups: [], timer: null, confetti: null,
        muted: localStorage.getItem(MUTE_KEY) === '1',
        sounds: { found: new Audio(foundSoundUrl), finish: new Audio(finishSoundUrl) },
        drag: null,
    });

    const on = (target, type, fn, opts) => {
        target.addEventListener(type, fn, opts);
        s.cleanups.push(() => target.removeEventListener(type, fn, opts));
    };

    // ---- DOM ----
    el.replaceChildren();
    const root = h('div', 'ws-root');
    el.appendChild(root);

    const title = h('div', 'ws-title', puzzle.name);
    const bar = h('div', 'ws-bar');
    const count = h('span', 'ws-count');
    const timer = h('span', 'ws-timer', clock(timeLimitMs));
    const tools = h('span', 'ws-tools');
    const mute = h('button', 'ws-mute');
    mute.type = 'button';
    tools.appendChild(mute);
    bar.append(count, timer, tools);

    const grid = h('div', 'ws-grid');
    grid.style.gridTemplateColumns = `repeat(${puzzle.size}, var(--ws-cell))`;
    const cells = puzzle.grid.map((row, r) => row.map((letter, c) => {
        const cell = h('div', 'ws-cell', letter);
        cell.dataset.r = r;
        cell.dataset.c = c;
        grid.appendChild(cell);
        return cell;
    }));
    const dragLine = h('div', 'ws-line');
    dragLine.style.background = DRAG_COLOR;
    dragLine.hidden = true;
    grid.appendChild(dragLine);

    const list = h('div', 'ws-words');
    const listItems = puzzle.originalWords.map((original) => {
        const key = original.replace(/\|+$/, '');
        const item = h('span', 'ws-word', display(original));
        if (!playable.has(key)) item.classList.add('ws-word--removed');
        list.appendChild(item);
        return { key, item };
    });

    const message = h('div', 'ws-message');

    // The game-over card pops up over the grid.
    const board = h('div', 'ws-board');
    const overlay = h('div', 'ws-overlay');
    overlay.hidden = true;
    board.append(grid, overlay);

    root.append(bar, board, h('div', 'ws-fade'), list, title, h('div', 'ws-fade'));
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
        cellSize = Math.floor((available - 8) / puzzle.size * 100) / 100; // fractional, so no leftover gap
        root.style.setProperty('--ws-cell', `${cellSize}px`);
        const fontRatio = window.innerWidth < 640 ? 0.35 : 0.30;
        root.style.setProperty('--ws-font', `${Math.round(cellSize * fontRatio)}px`);
        for (const { line, c } of s.lines) placeLine(line, ...c);
    };
    layout();
    on(window, 'resize', layout);

    // ---- Selection ----
    const cellAt = (x, y) => {
        const node = document.elementFromPoint(x, y);
        return node?.classList.contains('ws-cell') && grid.contains(node) ? node : null;
    };
    const coords = (cell) => [Number(cell.dataset.r), Number(cell.dataset.c)];

    const tryWord = (r1, c1, r2, c2) => {
        const path = lineCells(r1, c1, r2, c2);
        if (!path) return false;
        const word = path.map(([r, c]) => puzzle.grid[r][c]).join('|');
        if (!playable.has(word) || s.found.has(word)) return false;

        s.found.add(word);
        s.moves.push({ w: word, c: [r1, c1, r2, c2], t: Math.min(timeLimitMs, Math.round(performance.now() - s.startedAt)) });
        const line = h('div', 'ws-line');
        line.style.background = `rgba(${COLORS[(s.found.size - 1) % COLORS.length]},0.5)`;
        grid.appendChild(line);
        s.lines.push({ line, c: [r1, c1, r2, c2] });
        placeLine(line, r1, c1, r2, c2);
        listItems.filter((i) => i.key === word).forEach((i) => i.item.classList.add('ws-word--found'));
        renderCount();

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
        if (tryWord(r, c, r, c)) return; // single-cell word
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
        const left = timeLimitMs - (performance.now() - s.startedAt);
        timer.textContent = clock(left);
        timer.classList.toggle('ws-timer--low', left <= 60000);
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
        s.drag = null;
        dragLine.hidden = true;
        root.classList.add('ws-root--done');
        const durationMs = Math.min(timeLimitMs, Math.round(performance.now() - s.startedAt));
        const points = scoreFor(s.moves, timeLimitMs, playable.size);
        timer.textContent = clock(completed ? timeLimitMs - durationMs : 0);

        const close = h('button', 'ws-close', '✕');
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
        message.appendChild(h('p', 'ws-message__title', completed ? '🎉 Well done 🎉' : "Time's up! Game Over!!"));
        message.appendChild(h('span', 'ws-message__badge', 'SCORE'));
        message.appendChild(h('p', 'ws-message__points', points.toLocaleString()));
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
    const canvas = h('canvas', 'ws-confetti');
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
