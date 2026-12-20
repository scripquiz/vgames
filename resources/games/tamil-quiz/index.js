// Tamil Quiz (Bible) — game module for the Viviliam Games loader.
// Contract: init(el, ctx) / destroy(); ctx = {token, questionsUrl, mode, onFinish}.
// Live only: the questions are fetched with the session token (answers never reach the browser).
// The module reports one move per question, {q: position, a: answer, t: ms}, and the server marks them.
// Keep the limits below in step with App\Games\QuizMarker and App\Games\Verifiers\TamilQuizVerifier.
import { soundIcon } from '../icons.js';
import './tamil-quiz.css';

export const rules = [
    'Each correct answer earns 50 points, plus a bonus of 1 point for every 2 full seconds left on the timer (up to 15). Each question shows what it is worth.',
    'No marks are taken off for wrong answers. "Pick all that apply" needs every right choice and no wrong one.',
    'Answers are marked after you finish, and the correct answers appear with the leaderboard once the round ends.',
];

const MIN_MS = 500; // an answered question never reports less than this (TamilQuizVerifier::MIN_MS_PER_QUESTION)
const NUMBER_MAX_DIGITS = 7;
const ADVANCE_MS = 350;
const MUTE_KEY = 'vgames.tamil-quiz.muted';

let state = null;

function h(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
}

const BOLT = '<path d="M13 2 4 14h7l-1 8 9-12h-7z"/>';
function bonusPart(none, max) {
    const el = h('span', 'tq-points__bonus');
    el.innerHTML = `<svg viewBox="0 0 24 24" aria-hidden="true" fill="${none ? 'none' : 'currentColor'}" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round">${BOLT}${none ? '<path d="M3 3l18 18"/>' : ''}</svg>`;
    el.append(none ? '' : `+${max}`);
    el.title = none ? 'No bonus' : 'Speed bonus';
    return el;
}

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

/** Tiny WebAudio synth (no sound files). Created on the first tap, as browsers require a gesture. */
function createSynth() {
    let ac = null;
    const tone = (freq, dur, delay = 0, vol = 0.1) => {
        if (!ac) return;
        const t0 = ac.currentTime + delay;
        const osc = ac.createOscillator();
        const gain = ac.createGain();
        osc.type = 'triangle';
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
        // Neutral cues only: the browser does not know which answers are right.
        pick: () => tone(440, 0.08),
        lock: () => {
            tone(520, 0.1);
            tone(660, 0.12, 0.07);
        },
        timeout: () => tone(220, 0.2, 0, 0.07),
        finish: () => [523, 659, 784, 1047].forEach((f, i) => tone(f, 0.2, i * 0.11)),
        close() {
            ac?.close?.();
            ac = null;
        },
    };
}

/** Keeps only ASCII 0-9 (Tamil digits and everything else are dropped), at most seven of them. */
export const cleanNumber = (value) => String(value).replace(/[^0-9]/g, '').slice(0, NUMBER_MAX_DIGITS);

async function fetchQuestions(ctx) {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    const res = await fetch(ctx.questionsUrl || '/api/play/questions', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify({ token: ctx.token }),
    });
    if (!res.ok) throw new Error(String(res.status));
    const data = await res.json();
    if (!Array.isArray(data.questions) || data.questions.length === 0) throw new Error('empty');
    return { title: typeof data.title === 'string' ? data.title : '', subject: typeof data.subject === 'string' ? data.subject : '', questions: data.questions };
}

/** One renderer per question type. Each calls submit(answer) once the player has committed. */
const renderers = {
    tf(body, q, submit) {
        const row = h('div', 'tq-options tq-options--row');
        [[true, 'சரி', 'True'], [false, 'தவறு', 'False']].forEach(([value, ta, en]) => {
            const btn = h('button', 'tq-option tq-option--tf');
            btn.type = 'button';
            btn.append(h('span', 'tq-option__ta', ta), h('span', 'tq-option__en', en));
            btn.addEventListener('click', () => {
                btn.classList.add('is-picked');
                submit(value);
            });
            row.append(btn);
        });
        body.append(row);
    },

    single(body, q, submit) {
        const list = h('div', 'tq-options');
        q.options.forEach((text, index) => {
            const btn = h('button', 'tq-option', text);
            btn.type = 'button';
            btn.addEventListener('click', () => {
                btn.classList.add('is-picked');
                submit(index);
            });
            list.append(btn);
        });
        body.append(list);
    },

    multi(body, q, submit, synth) {
        const chosen = new Set();
        const list = h('div', 'tq-options');
        const confirm = h('button', 'tq-confirm', 'Submit answer');
        confirm.type = 'button';
        confirm.disabled = true;

        q.options.forEach((text, index) => {
            const btn = h('button', 'tq-option tq-option--check', text);
            btn.type = 'button';
            btn.setAttribute('role', 'checkbox');
            btn.setAttribute('aria-checked', 'false');
            btn.addEventListener('click', () => {
                synth.pick();
                if (chosen.has(index)) chosen.delete(index);
                else chosen.add(index);
                const on = chosen.has(index);
                btn.classList.toggle('is-picked', on);
                btn.setAttribute('aria-checked', String(on));
                confirm.disabled = chosen.size === 0;
            });
            list.append(btn);
        });

        confirm.addEventListener('click', () => submit([...chosen].sort((a, b) => a - b)));
        body.append(h('p', 'tq-hint', 'Choose every answer that applies.'), list, confirm);
    },

    number(body, q, submit) {
        const input = h('input', 'tq-number');
        input.type = 'text';
        input.inputMode = 'numeric';
        input.autocomplete = 'off';
        input.maxLength = NUMBER_MAX_DIGITS;
        input.placeholder = '0–9';
        input.setAttribute('aria-label', 'Your answer, digits 0 to 9 only');

        const confirm = h('button', 'tq-confirm', 'Submit answer');
        confirm.type = 'button';
        confirm.disabled = true;

        input.addEventListener('beforeinput', (e) => {
            // Block typed or pasted characters that are not ASCII digits before they appear.
            if (e.data && /[^0-9]/.test(e.data)) e.preventDefault();
        });
        input.addEventListener('input', () => {
            const cleaned = cleanNumber(input.value);
            if (cleaned !== input.value) input.value = cleaned;
            confirm.disabled = cleaned === '';
        });
        const send = () => {
            if (input.value !== '') submit(input.value);
        };
        input.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') send();
        });
        confirm.addEventListener('click', send);

        body.append(h('p', 'tq-hint', 'Whole numbers only, up to 7 digits (0–9).'), input, confirm);
        setTimeout(() => input.focus({ preventScroll: true }), 0);
    },
};

export function init(el, ctx) {
    destroy();

    const synth = createSynth();
    let muted = readStore(MUTE_KEY) === '1';
    const root = h('div', 'tq');
    el.replaceChildren(root);

    const s = {
        root,
        synth,
        timers: new Set(),
        raf: 0,
        destroyed: false,
    };
    state = s;

    const later = (fn, ms) => {
        const id = setTimeout(() => {
            s.timers.delete(id);
            if (!s.destroyed) fn();
        }, ms);
        s.timers.add(id);
    };

    // The mute button is shared by every screen, so it lives outside the question area.
    const mute = h('button', 'tq-mute');
    mute.type = 'button';
    const paintMute = () => {
        mute.innerHTML = soundIcon(muted);
        mute.setAttribute('aria-label', muted ? 'Sound off' : 'Sound on');
    };
    paintMute();
    const cue = (name) => {
        if (!muted) synth[name]();
    };
    mute.addEventListener('click', () => {
        synth.unlock();
        muted = !muted;
        writeStore(MUTE_KEY, muted ? '1' : '0');
        paintMute();
    });

    const stage = h('div', 'tq-stage');
    const title = h('div', 'tq-title');
    title.hidden = true;
    root.append(title, mute, stage);
    stage.append(h('p', 'tq-status', 'Loading questions…'));

    const fail = (text) => {
        stage.replaceChildren(h('p', 'tq-status tq-status--error', text));
    };

    if (!ctx.token) {
        fail('This quiz is only available in Live rounds.');
        return;
    }

    const startedAt = performance.now();
    const results = [];
    const spent = [];
    const skipped = [];
    let moves = [];

    function finish() {
        cancelAnimationFrame(s.raf);
        mute.hidden = true; // sound controls mean nothing once the quiz is over
        moves = results.filter(Boolean);
        cue('finish');
        const summedMs = moves.reduce((sum, move) => sum + move.t, 0);
        const durationMs = Math.round(Math.max(performance.now() - startedAt, summedMs));
        const answered = moves.filter((move) => move.a !== null).length;

        const card = h('div', 'tq-result');
        const pointsEl = h('div', 'tq-result__points', '…');
        const saved = h('p', 'tq-result__saved');
        const later = h('p', 'tq-result__later');
        const slot = h('div');
        slot.dataset.resultSlot = '';
        slot.dataset.ownResult = '';
        card.append(h('h2', 'tq-result__title', 'Your score'), pointsEl, saved, later, slot);
        stage.replaceChildren(card);

        // The server marks the answers, so the score sent here is only a placeholder.
        const outcome = ctx.onFinish({ score: 0, durationMs, moves });
        Promise.resolve(outcome).then((r) => {
            if (!r || typeof r.score !== 'number') {
                pointsEl.textContent = '–';
                return;
            }
            pointsEl.textContent = String(r.score);
            if (r.status === 'under_review') {
                saved.textContent = 'Score saved — it is under review.';
            } else {
                saved.textContent = 'Score saved';
                later.textContent = 'Leaderboard will be published after the round ends.';
            }
        });

    }

    // Skipped questions come back after the last one, with whatever time they had left.
    function ask(questions, index, revisit = false) {
        const q = questions[index];
        const limitMs = q.seconds * 1000;
        const priorMs = spent[index] ?? 0;
        const budgetMs = Math.max(0, limitMs - priorMs);
        const shownAt = performance.now();
        let locked = false;

        const bar = h('div', 'tq-timer__bar');
        const clock = h('span', 'tq-timer__text');
        const timer = h('div', 'tq-timer');
        timer.append(bar);

        const head = h('div', 'tq-head');
        const progress = h('span', 'tq-progress', `${index + 1} / ${questions.length}`);
        if (revisit) {
            const tag = h('span', 'tq-tag');
            tag.setAttribute('role', 'img');
            tag.setAttribute('aria-label', 'Skipped');
            tag.title = 'Skipped';
            tag.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 3-6.7"/><path d="M3 4v5h5"/></svg><span class="tq-tag__text">Skipped</span>';
            progress.append(tag);
        }
        const worth = h('span', revisit ? 'tq-points' : 'tq-points tq-points--bonus');
        worth.append(h('span', 'tq-points__score', String(q.points)), bonusPart(revisit, q.max_bonus));
        worth.setAttribute('aria-label', revisit
            ? `Worth ${q.points} points with no speed bonus`
            : `Worth ${q.points} points plus up to ${q.max_bonus} bonus points for speed`);
        head.append(progress, worth, clock);

        const body = h('div', 'tq-body');
        const skip = h('button', 'tq-skip', 'Skip');
        skip.type = 'button';

        const sticky = h('div', 'tq-sticky');
        // Stick just below the site header, which is itself sticky at the top.
        const siteHeader = document.querySelector('body > header');
        sticky.style.top = `${siteHeader ? siteHeader.offsetHeight : 0}px`;
        sticky.append(head, timer);

        stage.replaceChildren(sticky, h('h2', 'tq-question', q.question), body, ...(revisit ? [] : [skip]));

        // Each new question starts with the sticky header in view.
        const top = stage.getBoundingClientRect().top - (siteHeader ? siteHeader.offsetHeight : 0);
        if (top < 0) window.scrollBy({ top: top - 8, behavior: 'auto' });

        const settle = (answer, elapsed) => {
            if (locked) return;
            locked = true;
            cancelAnimationFrame(s.raf);
            stage.classList.add('is-locked');
            if (answer === undefined) {
                spent[index] = priorMs + elapsed;
                skipped.push(index);
            } else {
                results[index] = { q: q.position, a: answer, t: Math.round(priorMs + elapsed) };
                if (revisit) results[index].s = true;
            }
            later(() => {
                stage.classList.remove('is-locked');
                if (!revisit && index + 1 < questions.length) ask(questions, index + 1);
                else if (skipped.length > 0) ask(questions, skipped.shift(), true);
                else finish();
            }, ADVANCE_MS);
        };

        const submit = (answer) => {
            synth.unlock();
            cue('lock');
            settle(answer, Math.min(budgetMs, Math.max(MIN_MS, performance.now() - shownAt)));
        };

        skip.addEventListener('click', () => {
            synth.unlock();
            settle(undefined, Math.min(budgetMs, performance.now() - shownAt));
        });

        renderers[q.type]?.(body, q, submit, { pick: () => cue('pick') });
        if (!renderers[q.type]) {
            fail('This question could not be shown. Please reload the page.');
            return;
        }

        const tick = () => {
            const left = budgetMs - (performance.now() - shownAt);
            if (left <= 0) {
                cue('timeout');
                settle(null, budgetMs);
                return;
            }
            bar.style.transform = `scaleX(${left / limitMs})`;
            clock.textContent = `${Math.ceil(left / 1000)}s`;
            timer.classList.toggle('is-low', left <= 5000);
            s.raf = requestAnimationFrame(tick);
        };
        tick();
    }

    fetchQuestions(ctx)
        .then(({ title: quizTitle, subject, questions }) => {
            if (s.destroyed) return;
            const heading = subject ? (quizTitle ? `${subject} · ${quizTitle}` : subject) : quizTitle;
            title.textContent = heading;
            title.hidden = heading === '';
            ask(questions, 0);
        })
        .catch((error) => {
            if (s.destroyed) return;
            fail(
                error.message === '410'
                    ? 'The round closed before the quiz could start.'
                    : 'The questions could not be loaded. Please reload the page.',
            );
        });
}

export function destroy() {
    if (!state) return;
    state.destroyed = true;
    cancelAnimationFrame(state.raf);
    state.timers.forEach(clearTimeout);
    state.synth.close();
    state.root.remove();
    state = null;
}
