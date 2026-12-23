// Bible Wordle: find the five-letter Bible word in six guesses.
// Contract: init(el, ctx) / destroy(); ctx = {seed, mode, config, token, guessUrl, onFinish}.
// Live: the server holds the answer and colours each guess (play.guess); the client never knows
// the word until the game is over. Practice: a random word, coloured here, nothing saved.
// Moves: the guesses in order. WordleVerifier checks them against the guesses it coloured.
import data from './words.json';
import './wordle.css';

export const WORD_LENGTH = 5;
export const MAX_GUESSES = 6;
const FLIP_MS = 280;
const KEY_ROWS = ['ABCDEFG', 'HIJKLMN', 'OPQRSTU', 'VWXYZ'];

/** Drawn icons for the Enter and Delete keys, so their size doesn't depend on a phone's fallback font. */
const KEY_ICONS = {
    ENTER: '<svg class="wd-key-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M19 5v7a3 3 0 0 1-3 3H6M10 11l-4 4 4 4"/></svg>',
    BACK: '<svg class="wd-key-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 5H9l-6 7 6 7h12a1 1 0 0 0 1-1V6a1 1 0 0 0-1-1zM17 9l-6 6M11 9l6 6"/></svg>',
};
const RANK = { absent: 1, present: 2, correct: 3 };
const RESULTS = ['Genius!', 'Magnificent!', 'Impressive!', 'Splendid!', 'Great!', 'Phew!'];

let state = null;

/** Two passes, so a repeated letter is only marked as often as the answer has it. Mirrors WordleVerifier::colours. */
export function colours(guess, answer) {
    const result = Array(WORD_LENGTH).fill('absent');
    const left = {};
    for (let i = 0; i < WORD_LENGTH; i++) {
        if (guess[i] === answer[i]) result[i] = 'correct';
        else left[answer[i]] = (left[answer[i]] ?? 0) + 1;
    }
    for (let i = 0; i < WORD_LENGTH; i++) {
        if (result[i] === 'correct') continue;
        if (left[guess[i]] > 0) {
            result[i] = 'present';
            left[guess[i]] -= 1;
        }
    }
    return result;
}

const isWord = (word) => Object.prototype.hasOwnProperty.call(data.refs, word);

function h(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
}

const prefersReducedMotion = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;

function formatTime(ms) {
    const total = Math.max(0, Math.round(ms / 1000));
    const m = Math.floor(total / 60);
    const sec = total % 60;
    return m > 0 ? `${m}m ${String(sec).padStart(2, '0')}s` : `${sec}s`;
}

function confetti() {
    const canvas = h('canvas', 'wd-confetti');
    document.body.append(canvas);
    const c2d = canvas.getContext('2d');
    const palette = ['#0c7a61', '#34b895', '#e0a526', '#3b82f6', '#ef4444', '#a855f7'];
    canvas.width = window.innerWidth;
    canvas.height = window.innerHeight;
    const bits = Array.from({ length: 110 }, () => ({
        x: Math.random() * canvas.width,
        y: -20 - Math.random() * canvas.height * 0.5,
        vx: (Math.random() - 0.5) * 3,
        vy: 2 + Math.random() * 3,
        r: Math.random() * Math.PI,
        vr: (Math.random() - 0.5) * 0.3,
        w: 6 + Math.random() * 6,
        c: palette[Math.floor(Math.random() * palette.length)],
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

async function postGuess(url, token, guess) {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
    const res = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify({ token, guess }),
    });
    let body = {};
    try {
        body = await res.json();
    } catch {
        // An empty or HTML body: the status is enough.
    }
    return { status: res.status, ok: res.ok, data: body ?? {} };
}

export function init(el, ctx = {}) {
    destroy();
    el.replaceChildren();

    const ranked = ctx.mode === 'ranked' && Boolean(ctx.guessUrl) && Boolean(ctx.token);
    const reduced = prefersReducedMotion();
    // Practice: any word from the list. Live: only the server knows it.
    const practiceAnswer = ranked ? null : data.words[Math.floor(Math.random() * data.words.length)];

    const root = h('div', 'wd-root');
    el.append(root);

    const s = { el, root, timers: [], cleanups: [] };
    state = s;

    const later = (fn, ms) => {
        const id = setTimeout(() => {
            s.timers = s.timers.filter((t) => t !== id);
            if (state === s) fn();
        }, ms);
        s.timers.push(id);
        return id;
    };

    const head = h('div', 'wd-head');
    const title = h('p', 'wd-title', ranked ? 'Live round' : 'Practice');
    const count = h('span', 'wd-count', `0 / ${MAX_GUESSES}`);
    head.append(title, count);

    const toast = h('div', 'wd-toast');
    toast.setAttribute('role', 'status');
    toast.setAttribute('aria-live', 'polite');

    const board = h('div', 'wd-board');
    board.setAttribute('aria-label', 'Guesses');
    const rows = [];
    for (let r = 0; r < MAX_GUESSES; r++) {
        const row = h('div', 'wd-row');
        const tiles = [];
        for (let c = 0; c < WORD_LENGTH; c++) tiles.push(row.appendChild(h('div', 'wd-tile')));
        rows.push({ row, tiles });
        board.append(row);
    }

    const keyboard = h('div', 'wd-keys');
    keyboard.setAttribute('aria-label', 'Keyboard');
    const keyEls = {};
    const addKey = (row, key, label, extra = '') => {
        const b = h('button', `wd-key${extra}`, label);
        b.type = 'button';
        b.dataset.key = key;
        if (key === 'BACK') b.setAttribute('aria-label', 'Delete letter');
        if (key === 'ENTER') b.setAttribute('aria-label', 'Enter');
        if (KEY_ICONS[key]) b.innerHTML = KEY_ICONS[key];
        row.append(b);
        keyEls[key] = b;
        return b;
    };
    KEY_ROWS.forEach((letters, i) => {
        const row = h('div', 'wd-keyrow');
        const isLastRow = i === KEY_ROWS.length - 1;
        if (isLastRow) addKey(row, 'ENTER', '↵', ' wd-key--wide wd-key--enter');
        for (const ch of letters) addKey(row, ch, ch);
        if (isLastRow) addKey(row, 'BACK', '⌫', ' wd-key--wide');
        keyboard.append(row);
    });

    const boardWrap = h('div', 'wd-board-wrap');
    boardWrap.append(board, toast);

    root.append(head, boardWrap, keyboard);

    const guesses = [];
    let current = '';
    let busy = false;
    let over = false;
    let startedAt = null;
    const known = {};

    const say = (text, ms = 1800) => {
        toast.textContent = text;
        toast.classList.add('is-shown');
        later(() => toast.classList.remove('is-shown'), ms);
    };

    const paintCurrent = () => {
        const { tiles } = rows[guesses.length];
        tiles.forEach((tile, i) => {
            tile.textContent = current[i] ?? '';
            tile.classList.toggle('is-filled', i < current.length);
        });
    };

    const shake = () => {
        const { row } = rows[guesses.length];
        if (reduced) return;
        row.classList.remove('is-shake');
        void row.offsetWidth;
        row.classList.add('is-shake');
        later(() => row.classList.remove('is-shake'), 500);
    };

    const paintKeys = (word, result) => {
        [...word].forEach((ch, i) => {
            if ((RANK[result[i]] ?? 0) > (RANK[known[ch]] ?? 0)) {
                known[ch] = result[i];
                keyEls[ch].dataset.state = result[i];
            }
        });
    };

    /** Reveals a coloured row; tiles flip one after another unless motion is reduced. */
    const reveal = (rowIndex, word, result, done) => {
        const { tiles } = rows[rowIndex];
        const step = reduced ? 0 : FLIP_MS;
        tiles.forEach((tile, i) => {
            later(() => {
                tile.textContent = word[i];
                tile.dataset.state = result[i];
                tile.classList.add('is-revealed');
            }, i * step);
        });
        later(() => {
            paintKeys(word, result);
            done();
        }, WORD_LENGTH * step + (reduced ? 0 : 120));
    };

    const finish = async (solved, answer, reference) => {
        over = true;
        const durationMs = Math.round(performance.now() - (startedAt ?? performance.now()));
        count.textContent = solved ? `${guesses.length} / ${MAX_GUESSES}` : `X / ${MAX_GUESSES}`;

        const overlay = h('div', 'wd-overlay');
        const card = h('div', 'wd-result');
        card.setAttribute('role', 'dialog');
        card.setAttribute('aria-label', 'Results');
        card.append(h('h2', 'wd-result-title', solved ? RESULTS[guesses.length - 1] : 'Not this time'));
        const word = h('p', 'wd-result-word');
        [...(answer ?? '')].forEach((ch) => word.append(h('span', '', ch)));
        card.append(word);
        if (reference) card.append(h('p', 'wd-result-ref', reference));
        const stats = h('dl', 'wd-result-list');
        for (const [k, v] of [['Guesses', solved ? `${guesses.length} of ${MAX_GUESSES}` : `— of ${MAX_GUESSES}`], ['Time taken', formatTime(durationMs)]]) {
            stats.append(h('dt', '', k), h('dd', '', v));
        }
        card.append(stats);
        const slot = h('div', 'wd-result-slot');
        slot.dataset.resultSlot = '';
        slot.setAttribute('data-own-result', '');
        const close = h('button', 'wd-result-close', 'Close');
        close.type = 'button';
        close.addEventListener('click', () => overlay.remove());
        slot.append(close);
        card.append(slot);
        overlay.append(card);
        root.append(overlay);
        close.focus({ preventScroll: true });

        if (solved && !reduced) s.cleanups.push(confetti());

        const saved = await ctx.onFinish?.({ score: solved ? guesses.length : 0, durationMs, moves: [...guesses] });
        if (!ranked || state !== s || !saved) return;
        const line = saved.status === 'under_review'
            ? h('p', 'wd-saved wd-saved--review', 'Saved — your game is under review.')
            : h('p', 'wd-saved', solved
                ? 'Saved. The leaderboard is published after the round ends.'
                : 'Saved. Only players who solve it are listed on the leaderboard.');
        slot.prepend(line);
    };

    const afterGuess = (word, result, solved, out, answer, reference) => {
        const rowIndex = guesses.length;
        guesses.push(word);
        current = '';
        reveal(rowIndex, word, result, () => {
            count.textContent = `${guesses.length} / ${MAX_GUESSES}`;
            busy = false;
            if (solved || out) finish(solved, answer, reference);
        });
    };

    const submit = async () => {
        if (current.length < WORD_LENGTH) {
            shake();
            say('Not enough letters');
            return;
        }
        const word = current;
        if (!isWord(word)) {
            shake();
            say('Not in word list');
            return;
        }
        startedAt ??= performance.now();
        busy = true;

        if (!ranked) {
            const result = colours(word, practiceAnswer);
            const solved = word === practiceAnswer;
            const out = guesses.length + 1 >= MAX_GUESSES;
            afterGuess(word, result, solved, out, practiceAnswer, data.refs[practiceAnswer]);
            return;
        }

        let res;
        try {
            res = await postGuess(ctx.guessUrl, ctx.token, word);
        } catch {
            res = { status: 0, ok: false, data: {} };
        }
        if (state !== s) return;

        if (res.status === 422) {
            busy = false;
            shake();
            say(res.data?.message ?? 'Not in word list');
            return;
        }
        if (res.status === 409 && res.data?.over) {
            // The server already ended this game (another tab, say): show how it finished.
            busy = false;
            finish(Boolean(res.data.solved), res.data.answer, res.data.reference);
            return;
        }
        if (!res.ok) {
            busy = false;
            say(res.status === 410 ? 'The round has closed.' : res.status === 419 ? 'Your session expired. Please reload the page.' : 'Could not check that guess. Try again.', 2600);
            return;
        }
        const d = res.data;
        afterGuess(word, d.result, Boolean(d.solved), Boolean(d.over), d.answer, d.reference);
    };

    const press = (key) => {
        if (over || busy) return;
        if (key === 'ENTER') {
            submit();
            return;
        }
        if (key === 'BACK') {
            current = current.slice(0, -1);
            paintCurrent();
            return;
        }
        if (/^[A-Z]$/.test(key) && current.length < WORD_LENGTH) {
            startedAt ??= performance.now();
            current += key;
            paintCurrent();
        }
    };

    keyboard.addEventListener('click', (e) => {
        const b = e.target.closest('.wd-key');
        if (b) press(b.dataset.key);
    });

    const onKey = (e) => {
        if (e.ctrlKey || e.metaKey || e.altKey) return;
        if (e.target instanceof HTMLElement && e.target.closest('input, textarea, select, [contenteditable]')) return;
        let key = null;
        if (e.key === 'Enter') key = 'ENTER';
        else if (e.key === 'Backspace') key = 'BACK';
        else if (/^[a-z]$/i.test(e.key)) key = e.key.toUpperCase();
        if (!key) return;
        // Enter on a focused button would also click it.
        if (key === 'ENTER' && e.target instanceof HTMLElement && e.target.closest('button')) return;
        e.preventDefault();
        press(key);
    };
    document.addEventListener('keydown', onKey);
    s.cleanups.push(() => document.removeEventListener('keydown', onKey));
}

export function destroy() {
    if (!state) return;
    const s = state;
    state = null;
    s.timers.forEach(clearTimeout);
    s.cleanups.forEach((fn) => fn());
    s.root.remove();
}
