import { createRng } from '../word-search/generator.js';
import { numbersIcon, shuffleIcon, soundIcon } from '../icons.js';
import foundSound from '../name-search/sounds/found.mp3';
import finishSound from '../name-search/sounds/finish.mp3';
import { createBoard } from './board.js';
import { LEGACY_STAGES, LIVE_STAGES, MAX_MOVES, PRACTICE_SIZES, SCORING, SIZES, createRun, isSolved, scramble, slide } from './engine.js';
import './slide-puzzle.css';

const pictures = import.meta.glob('./sets/*/picture.svg', { eager: true, query: '?url', import: 'default' });
const details = import.meta.glob('./sets/*/set.json', { eager: true, import: 'default' });
const SCENES = Object.fromEntries(
    Object.keys(details).map((path) => {
        const id = path.split('/')[2];

        return [id, { ...details[path], image: pictures[`./sets/${id}/picture.svg`] }];
    }),
);

/** A picture from the server, shaped like a built-in scene. */
const fromPicture = (picture) => ({
    title: picture.title,
    reference: picture.reference,
    verseEn: picture.verse_en,
    referenceTa: picture.reference_ta,
    verseTa: picture.verse_ta,
    image: picture.image,
});

const FALLBACK_SCENE = 'storm';
const MUTE_KEY = 'vgames.slide-puzzle.muted';
const PREFS_KEY = 'vgames.slide-puzzle.practice';
const CLEAN_MS = 1200;
const REVEAL_MS = 10000;
/** Show the picture's verse on the end-of-game panels. Set to true to bring it back. */
const SHOW_END_VERSE = false;
const MIN_GAP_MS = 60;

export const rules = [
    'Slide the tiles to rebuild the picture. Tap any tile in line with the gap, swipe, or use the arrow keys.',
    'One picture on a 4×4 board, against the clock.',
    'A finished board scores its points plus a move bonus, and 1 point per second left on the clock. Fewer moves earn a bigger bonus.',
    'Out of time? Each tile you moved home still scores 10 points.',
    'Hold Peek to see the full picture. The first 3 peeks are free, then each costs 25 points. Numbers cost 200 points and turn off Peek.',
];

let state = null;

const h = (tag, className, text) => {
    const el = document.createElement(tag);
    if (className) {
        el.className = className;
    }
    if (text !== undefined) {
        el.textContent = text;
    }

    return el;
};

const clock = (ms) => {
    const total = Math.ceil(Math.max(0, ms) / 1000);

    return `${String(Math.floor(total / 60)).padStart(2, '0')}:${String(total % 60).padStart(2, '0')}`;
};

const randomSeed = () => Array.from(crypto.getRandomValues(new Uint8Array(8)), (b) => b.toString(16).padStart(2, '0')).join('');

const readPrefs = () => {
    try {
        return JSON.parse(localStorage.getItem(PREFS_KEY)) ?? {};
    } catch {
        return {};
    }
};

export function init(el, ctx) {
    destroy();

    const s = (state = {
        ctx,
        cleanups: [],
        muted: localStorage.getItem(MUTE_KEY) === '1',
        sounds: { found: new Audio(foundSound), finish: new Audio(finishSound) },
        audio: null,
        interval: null,
        confetti: null,
    });

    s.on = (target, type, fn, options) => {
        target.addEventListener(type, fn, options);
        s.cleanups.push(() => target.removeEventListener(type, fn, options));
    };
    s.later = (fn, ms) => {
        const id = setTimeout(fn, ms);
        s.cleanups.push(() => clearTimeout(id));

        return id;
    };

    s.root = h('div', 'sp-root');
    el.appendChild(s.root);

    if (ctx.mode === 'practice') {
        practice(s);
    } else {
        live(s);
    }
}

export function destroy() {
    const s = state;
    if (!s) {
        return;
    }

    clearInterval(s.interval);
    s.cleanups.forEach((fn) => fn());
    s.confetti?.();
    Object.values(s.sounds).forEach((audio) => audio.pause());
    s.audio?.close().catch(() => {});
    s.root.remove();
    state = null;
}

/* Sound and vibration */

function play(s, name) {
    if (s.muted) {
        return;
    }
    const audio = s.sounds[name];
    audio.currentTime = 0;
    audio.play().catch(() => {});
}

function tick(s, pitch = 320) {
    if (s.muted || !window.AudioContext) {
        return;
    }
    s.audio ??= new AudioContext();
    const now = s.audio.currentTime;
    const oscillator = s.audio.createOscillator();
    const gain = s.audio.createGain();
    oscillator.type = 'triangle';
    oscillator.frequency.setValueAtTime(pitch, now);
    oscillator.frequency.exponentialRampToValueAtTime(pitch / 2, now + 0.06);
    gain.gain.setValueAtTime(0.12, now);
    gain.gain.exponentialRampToValueAtTime(0.001, now + 0.07);
    oscillator.connect(gain).connect(s.audio.destination);
    oscillator.start(now);
    oscillator.stop(now + 0.08);
}

function buzz(s, pattern) {
    if (!s.muted) {
        navigator.vibrate?.(pattern);
    }
}

function muteButton(s) {
    const button = h('button', 'sp-mute');
    button.type = 'button';
    const paint = () => {
        button.innerHTML = soundIcon(s.muted);
        button.dataset.muted = s.muted ? '1' : '0';
        button.title = button.ariaLabel = s.muted ? 'Turn sound on' : 'Turn sound off';
    };
    paint();
    s.on(button, 'click', () => {
        s.muted = !s.muted;
        localStorage.setItem(MUTE_KEY, s.muted ? '1' : '0');
        paint();
    });

    return button;
}

/* Shared pieces */

function verseBlock(scene) {
    const block = h('div', 'sp-verse');
    const english = h('blockquote', null, scene.verseEn);
    const tamil = h('blockquote', null, scene.verseTa);
    tamil.lang = 'ta';
    const reference = h('p', 'sp-verse__ref', scene.reference);
    const referenceTa = h('p', 'sp-verse__ref', scene.referenceTa);
    referenceTa.lang = 'ta';
    block.append(english, reference, tamil, referenceTa);

    return block;
}

/** Board plus the peek picture and an overlay for verses and results. */
function stageArea(s, onSlide, isActive) {
    const wrap = h('div', 'sp-stage');
    const board = createBoard({ on: s.on, onSlide, isActive });
    const full = h('img', 'sp-full');
    full.alt = 'The finished picture';
    full.hidden = true;
    board.el.appendChild(full);
    const overlay = h('div', 'sp-overlay');
    overlay.hidden = true;
    wrap.append(board.el, overlay);

    return { wrap, board, full, overlay };
}

const iconButton = (svg, label) => {
    const button = h('button', 'sp-mute');
    button.type = 'button';
    button.innerHTML = svg;
    button.title = button.ariaLabel = label;

    return button;
};

/** Press and hold to see the full picture. */
function peekButton(s, full, canPeek, onPeek) {
    const button = h('button', 'sp-button sp-peek', 'Peek');
    button.type = 'button';
    let holding = false;
    const show = () => {
        if (holding || !canPeek()) {
            return;
        }
        holding = true;
        full.hidden = false;
        onPeek();
    };
    const hide = () => {
        holding = false;
        full.hidden = true;
    };

    s.on(button, 'pointerdown', (event) => {
        event.preventDefault();
        button.setPointerCapture?.(event.pointerId);
        show();
    });
    ['pointerup', 'pointercancel', 'lostpointercapture', 'blur'].forEach((type) => s.on(button, type, hide));
    s.on(button, 'contextmenu', (event) => event.preventDefault());
    s.on(button, 'keydown', (event) => {
        if ((event.key === ' ' || event.key === 'Enter') && !event.repeat) {
            event.preventDefault();
            show();
        }
    });
    s.on(button, 'keyup', hide);

    return { button, hide };
}

/* Live: one picture board (older rounds: three boards) under one clock */

function live(s) {
    const limitMs = (Number(s.ctx.config?.time_limit) || 600) * 1000;
    // Rounds from before pictures have no puzzle id and keep their three boards.
    const legacy = !s.ctx.puzzleId;
    const stages = legacy ? LEGACY_STAGES : LIVE_STAGES;
    const picture = s.ctx.config?.picture ? fromPicture(s.ctx.config.picture) : SCENES[FALLBACK_SCENE];
    const sceneOf = (index) => (legacy ? SCENES[stages[index].scene] : picture);
    const run = createRun(String(s.ctx.seed), limitMs, stages);
    const moves = [];
    const startedAt = performance.now();
    let pausedTotal = 0;
    let pausedAt = null;
    let lastSlideAt = -MIN_GAP_MS;
    let over = false;
    let asking = false;
    let showNumbers = false;

    const now = () => Math.round((pausedAt ?? performance.now()) - startedAt - pausedTotal);
    const playing = () => !over && !asking && pausedAt === null && !isSolved(run.tiles);

    const bar = h('div', 'sp-bar');
    const count = h('div', 'sp-count');
    const timer = h('div', 'sp-timer', clock(limitMs));
    const tools = h('div', 'sp-tools');
    tools.appendChild(muteButton(s));
    const numbers = iconButton(numbersIcon(), '');
    const lead = h('div', 'sp-lead');
    lead.append(count, numbers);
    bar.append(lead, timer, tools);

    const { wrap, board, full, overlay } = stageArea(s, onSlide, playing);
    const peek = peekButton(s, full, () => playing() && !run.numbersUsed, () => {
        const t = now();
        if (t >= limitMs) {
            return;
        }
        run.peek();
        moves.push({ t, i: -1 });
        paintPeek();
    });
    const movesLabel = h('span', 'sp-moves');
    const controls = h('div', 'sp-controls');
    controls.append(movesLabel, peek.button);
    s.root.append(bar, wrap, controls);

    function paintPeek() {
        const free = SCORING.freePeeks - run.peeks;
        peek.button.textContent = free > 0 ? `Peek (${free} free)` : `Peek −${SCORING.peekCost}`;
        peek.button.disabled = over || run.numbersUsed;
    }

    function paintNumbers() {
        numbers.ariaPressed = showNumbers ? 'true' : 'false';
        numbers.title = numbers.ariaLabel = showNumbers
            ? 'Hide numbers'
            : run.numbersUsed ? 'Show numbers' : `Show numbers (−${SCORING.numbersCost})`;
        board.numbers(showNumbers);
    }

    /** The first turn-on costs points and ends Peek for this game; after that it toggles freely. */
    function toggleNumbers() {
        if (run.numbersUsed) {
            showNumbers = !showNumbers;
            paintNumbers();

            return;
        }
        if (!playing() || now() >= limitMs) {
            return;
        }

        asking = true;
        peek.hide();
        const panel = h('div', 'sp-panel sp-panel--ask');
        const yes = h('button', 'sp-button sp-button--primary', 'Show');
        const no = h('button', 'sp-button', 'Cancel');
        yes.type = no.type = 'button';
        const actions = h('div', 'sp-actions');
        actions.append(yes, no);
        panel.append(
            h('p', 'sp-panel__title', 'Show numbers?'),
            h('p', 'sp-ask', `This costs ${SCORING.numbersCost} points, and Peek will be turned off for the rest of this game.`),
            actions,
        );
        overlay.textContent = '';
        overlay.appendChild(panel);
        overlay.hidden = false;
        yes.focus();

        const close = () => {
            asking = false;
            overlay.hidden = true;
            overlay.textContent = '';
        };
        yes.addEventListener('click', () => {
            close();
            const t = now();
            if (over || t >= limitMs) {
                return;
            }
            run.useNumbers();
            moves.push({ t, i: -2 });
            showNumbers = true;
            paintNumbers();
            paintPeek();
        });
        no.addEventListener('click', close);
    }
    s.on(numbers, 'click', toggleNumbers);

    function paintStatus() {
        count.textContent = stages.length > 1 ? `${run.stage + 1}/${stages.length}` : '';
        movesLabel.textContent = `Moves: ${run.stageMoves}`;
    }

    function deal() {
        const stage = stages[run.stage];
        const scene = sceneOf(run.stage);
        full.src = scene.image;
        board.set({ ...stage, tiles: run.tiles, image: scene.image });
        paintNumbers();
        paintStatus();
        paintPeek();
    }

    function onSlide(i) {
        const t = now();
        if (t >= limitMs) {
            finish(true);

            return;
        }
        if (t - lastSlideAt < MIN_GAP_MS || moves.length >= MAX_MOVES) {
            return;
        }
        const result = run.move(t, i);
        if (!result) {
            return;
        }
        lastSlideAt = t;
        moves.push({ t, i });
        board.render({ flash: true });
        tick(s);
        buzz(s, 12);
        paintStatus();

        if (result.solved) {
            solved(t);
        }
    }

    function solved(t) {
        board.solve();
        peek.hide();
        buzz(s, [40, 60, 40]);
        if (run.done) {
            finish(false, t);

            return;
        }

        play(s, 'found');
        pausedAt = performance.now();
        const scene = sceneOf(run.stage);
        const points = run.boardScores[run.stage];

        s.later(() => {
            const panel = h('div', 'sp-panel');
            const next = h('button', 'sp-button sp-button--primary', 'Next picture');
            next.type = 'button';
            panel.append(h('p', 'sp-panel__title', `${scene.title} · +${points}`), verseBlock(scene), next);
            overlay.textContent = '';
            overlay.appendChild(panel);
            overlay.hidden = false;

            let moved = false;
            const advance = () => {
                if (moved) {
                    return;
                }
                moved = true;
                clearTimeout(auto);
                overlay.hidden = true;
                pausedTotal += performance.now() - pausedAt;
                pausedAt = null;
                run.nextStage(t);
                deal();
                board.el.scrollIntoView({ block: 'nearest' });
            };
            const auto = s.later(advance, REVEAL_MS);
            next.addEventListener('click', advance);
        }, CLEAN_MS);
    }

    function finish(timedOut, solvedAt) {
        if (over) {
            return;
        }
        over = true;
        asking = false;
        clearInterval(s.interval);
        peek.hide();
        peek.button.disabled = true;
        numbers.disabled = true;

        const durationMs = timedOut ? limitMs : solvedAt;
        const score = run.score(durationMs);
        timer.textContent = clock(limitMs - durationMs);
        play(s, 'finish');

        const message = h('div', 'message');
        const close = h('button', 'sp-close', '✕');
        close.type = 'button';
        close.ariaLabel = 'Close';
        const title = h('p', 'message__title', timedOut ? "Time's up! Game Over!!" : '🎉 Well done 🎉');
        const points = h('p', 'message__points', score.total.toLocaleString());
        const breakdown = h('dl', 'sp-breakdown');
        [
            [stages.length > 1 ? `Pictures finished (${run.boardScores.length}/${stages.length})` : 'Picture finished', score.boards],
            ['Tiles brought home', score.unfinished],
            ['Time bonus', score.timeBonus],
            ['Extra peeks', -score.peekPenalty],
            ['Numbers shown', -score.numbersPenalty],
        ].forEach(([label, value]) => {
            if (value) {
                breakdown.append(h('dt', null, label), h('dd', null, value.toLocaleString()));
            }
        });
        message.append(close, title, points, breakdown);
        if (!timedOut && SHOW_END_VERSE) {
            message.appendChild(verseBlock(sceneOf(run.stage)));
        }
        const result = h('div');
        result.dataset.resultSlot = '';
        message.appendChild(result);

        overlay.textContent = '';
        overlay.appendChild(message);
        overlay.hidden = true;
        s.later(() => {
            overlay.hidden = false;
            board.el.scrollIntoView({ block: 'nearest' });
            if (!timedOut) {
                s.confetti = startConfetti();
            }
        }, timedOut ? 400 : CLEAN_MS);

        close.addEventListener('click', () => {
            overlay.hidden = true;
            close.remove();
            s.root.appendChild(message);
        });

        s.ctx.onFinish?.({ score: score.total, durationMs, moves });
    }

    s.interval = setInterval(() => {
        if (over || pausedAt !== null) {
            return;
        }
        const left = limitMs - now();
        timer.textContent = clock(left);
        timer.classList.toggle('sp-timer--low', left <= 60000);
        if (left <= 0) {
            finish(true);
        }
    }, 250);

    deal();
}

/* Practice: any size and picture, no clock limit */

function practice(s) {
    const prefs = readPrefs();
    const uploaded = Object.fromEntries((s.ctx.config?.pictures ?? []).map((picture) => [`pic-${picture.id}`, fromPicture(picture)]));
    // Built-in drawings only show when no pictures are uploaded, so practice is never empty.
    const scenes = Object.keys(uploaded).length > 0 ? uploaded : SCENES;
    let size = PRACTICE_SIZES.includes(prefs.size) ? prefs.size : '3x3';
    let sceneId = scenes[prefs.scene] ? prefs.scene : Object.keys(scenes)[0];
    let tiles = [];
    let moves = 0;
    let startedAt = 0;
    let done = false;
    // The first board follows the page's seed; "Shuffle" draws fresh ones.
    let seed = String(s.ctx.seed || randomSeed());

    const playing = () => !done;

    const picker = (label, options, value) => {
        const select = document.createElement('select');
        select.className = 'sp-select';
        select.title = select.ariaLabel = label;
        options.forEach(([key, text]) => select.add(new Option(text, key, false, key === value)));

        return select;
    };

    const settings = h('div', 'sp-settings');
    const sizes = picker('Size', PRACTICE_SIZES.map((key) => [key, key.replace('x', '×')]), size);
    const scenePicker = picker('Picture', Object.entries(scenes).map(([key, scene]) => [key, scene.title]), sceneId);
    settings.append(sizes, scenePicker);

    let showNumbers = Boolean(prefs.numbers);
    const numbers = iconButton(numbersIcon(), '');
    const paintNumbers = () => {
        numbers.ariaPressed = showNumbers ? 'true' : 'false';
        numbers.title = numbers.ariaLabel = showNumbers ? 'Hide numbers' : 'Show numbers';
    };
    paintNumbers();
    const fresh = iconButton(shuffleIcon(), 'Shuffle');

    const bar = h('div', 'sp-bar');
    const count = h('span', 'sp-moves');
    const timer = h('div', 'sp-timer', '00:00');
    const tools = h('div', 'sp-tools');
    tools.append(fresh, muteButton(s));
    const lead = h('div', 'sp-lead');
    lead.appendChild(numbers);
    bar.append(lead, timer, tools);

    const { wrap, board, full, overlay } = stageArea(s, onSlide, playing);
    const peek = peekButton(s, full, playing, () => {});
    const controls = h('div', 'sp-controls');
    controls.append(count, peek.button);
    const result = h('div', 'sp-result');
    s.root.append(settings, bar, wrap, controls, result);

    const save = () => localStorage.setItem(PREFS_KEY, JSON.stringify({ size, scene: sceneId, numbers: showNumbers }));
    const paintMoves = () => (count.textContent = `Moves: ${moves}`);

    function deal() {
        const { cols, rows } = SIZES[size];
        const scene = scenes[sceneId];
        // Portrait sizes crop the picture with object-fit, so any scene fits any size.
        tiles = scramble(cols, rows, `practice:${seed}`).tiles;
        moves = 0;
        done = false;
        startedAt = performance.now();
        overlay.hidden = true;
        peek.button.disabled = false;
        result.textContent = '';
        s.confetti?.();
        full.src = scene.image;
        board.set({ cols, rows, tiles, image: scene.image });
        board.numbers(showNumbers);
        timer.textContent = '00:00';
        paintMoves();
    }

    function onSlide(i) {
        const steps = slide(tiles, SIZES[size].cols, i);
        if (!steps) {
            return;
        }
        moves += steps;
        board.render({ flash: true });
        tick(s);
        buzz(s, 12);
        paintMoves();
        if (isSolved(tiles)) {
            solved();
        }
    }

    function solved() {
        done = true;
        peek.hide();
        peek.button.disabled = true;
        board.solve();
        play(s, 'finish');
        buzz(s, [40, 60, 40]);

        const durationMs = Math.round(performance.now() - startedAt);
        const scene = scenes[sceneId];
        const panel = h('div', 'sp-panel');
        // Same rounding as the running timer, so the result matches what it showed.
        const time = clock(Math.floor(durationMs / 1000) * 1000);
        timer.textContent = time;
        const stats = h('dl', 'sp-breakdown');
        stats.append(h('dt', null, 'Moves'), h('dd', null, moves.toLocaleString()));
        panel.append(
            h('p', 'sp-panel__title', `🎉 ${scene.title} solved 🎉`),
            h('p', 'message__points', time),
            stats,
        );
        if (SHOW_END_VERSE) {
            panel.appendChild(verseBlock(scene));
        }
        const slot = h('div');
        slot.dataset.resultSlot = '';
        panel.appendChild(slot);
        // The panel sits below the board so the finished picture stays visible.
        // Once the picture has had its moment, bring the verse on screen.
        result.textContent = '';
        result.appendChild(panel);
        s.later(() => panel.scrollIntoView({ block: 'nearest', behavior: 'smooth' }), CLEAN_MS);
        s.confetti = startConfetti();
        s.ctx.onFinish?.({ score: 0, durationMs, moves: [] });
    }

    const change = () => {
        size = sizes.value;
        sceneId = scenePicker.value;
        save();
        deal();
    };
    s.on(sizes, 'change', change);
    s.on(scenePicker, 'change', change);
    s.on(numbers, 'click', () => {
        showNumbers = !showNumbers;
        paintNumbers();
        board.numbers(showNumbers);
        save();
    });
    s.on(fresh, 'click', () => {
        seed = randomSeed();
        deal();
    });

    s.interval = setInterval(() => {
        if (!done) {
            timer.textContent = clock(Math.floor((performance.now() - startedAt) / 1000) * 1000);
        }
    }, 250);

    deal();
}

/** A short burst of confetti over the whole page. Returns a function that removes it. */
function startConfetti() {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return null;
    }

    const canvas = h('canvas', 'sp-confetti');
    document.body.appendChild(canvas);
    const context = canvas.getContext('2d');
    canvas.width = window.innerWidth;
    canvas.height = window.innerHeight;

    const rng = createRng(randomSeed());
    const colors = ['#f59e0b', '#ef4444', '#10b981', '#3b82f6', '#a855f7', '#ec4899'];
    const bits = Array.from({ length: 140 }, () => ({
        x: rng.int(canvas.width),
        y: -rng.int(canvas.height),
        size: 5 + rng.int(6),
        speed: 2 + rng.int(4),
        drift: rng.int(3) - 1,
        spin: rng.int(360),
        color: colors[rng.int(colors.length)],
    }));

    let frame = null;
    const startedAt = performance.now();
    const stop = () => {
        cancelAnimationFrame(frame);
        canvas.remove();
    };
    const draw = () => {
        context.clearRect(0, 0, canvas.width, canvas.height);
        bits.forEach((bit) => {
            bit.y += bit.speed;
            bit.x += bit.drift;
            bit.spin += 6;
            context.save();
            context.translate(bit.x, bit.y);
            context.rotate((bit.spin * Math.PI) / 180);
            context.fillStyle = bit.color;
            context.fillRect(-bit.size / 2, -bit.size / 4, bit.size, bit.size / 2);
            context.restore();
        });
        if (performance.now() - startedAt > 4000) {
            stop();

            return;
        }
        frame = requestAnimationFrame(draw);
    };
    frame = requestAnimationFrame(draw);

    return stop;
}
