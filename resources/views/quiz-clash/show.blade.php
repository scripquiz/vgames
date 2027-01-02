@extends('layouts.app', ['title' => 'Quiz Clash'])

@section('content')
    <div class="mx-auto max-w-2xl space-y-6">
        <header class="mb-2.5">
            <div class="flex items-center justify-between gap-3">
                <h1 class="min-w-0 truncate text-2xl font-extrabold text-slate-900 sm:text-4xl">Quiz Clash</h1>
                <button type="button" popovertarget="how-to-play" aria-label="How to play" class="inline-grid size-9 shrink-0 cursor-pointer place-items-center rounded-full bg-indigo-50 text-indigo-700 transition hover:bg-indigo-100">
                    <svg viewBox="0 0 20 20" fill="currentColor" class="size-5" aria-hidden="true">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm1-11.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0ZM9 9a1 1 0 0 1 2 0v5a1 1 0 1 1-2 0V9Z" clip-rule="evenodd" />
                    </svg>
                </button>
            </div>
        </header>

        <div id="how-to-play" popover class="mode-help">
            <h2 class="text-lg font-extrabold text-slate-900">How to play Quiz Clash</h2>
            @include('games.how-to-play.quiz-clash')
            <button type="button" popovertarget="how-to-play" popovertargetaction="hide" class="btn btn-primary w-full">Got it</button>
        </div>

        @guest
            <section class="card px-5 py-4 text-sm text-slate-600">
                <a href="{{ route('login') }}" class="font-semibold text-indigo-700">Log in</a> to join a Quiz Clash game.
            </section>
        @else
            @unless ($canPlay)
                <section class="card px-5 py-4 text-sm text-slate-600">Verify your email and wait for approval to play.</section>
            @endunless

            <section id="qc" class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-xl shadow-indigo-900/5" aria-live="polite"
                data-state-url="{{ route('quiz-clash.state') }}"
                data-join-url="{{ route('quiz-clash.join') }}"
                data-answer-url="{{ route('quiz-clash.answer') }}"
                data-leave-url="{{ route('quiz-clash.leave') }}"
                data-csrf="{{ csrf_token() }}">
                <div class="flex items-center justify-between gap-3 bg-gradient-to-r from-indigo-600 to-violet-600 px-5 py-3 text-white">
                    <p class="flex min-w-0 items-center gap-2 text-sm font-semibold">
                        <span id="qc-status-icon" class="shrink-0"></span>
                        <span id="qc-status" class="truncate">Loading&hellip;</span>
                    </p>
                    <div class="flex shrink-0 items-center gap-2">
                        <p id="qc-players" class="hidden items-center gap-1.5 rounded-full bg-white/20 px-3 py-1 text-sm font-bold tabular-nums"></p>
                        <button id="qc-sound" type="button" class="flex h-8 w-8 items-center justify-center rounded-full bg-white/20 transition hover:bg-white/30" aria-label="Mute sound" title="Sound on/off"></button>
                    </div>
                </div>
                <div id="qc-timer" class="hidden border-b border-slate-100 px-5 pb-4 pt-3">
                    <div class="flex items-center justify-between">
                        <span id="qc-timer-label" class="text-xs font-bold uppercase tracking-wide text-slate-500"></span>
                        <span class="flex items-center gap-1.5 text-3xl font-extrabold tabular-nums text-slate-900"><span id="qc-clock-icon" class="text-indigo-600"></span><span id="qc-clock"></span></span>
                    </div>
                    <div class="mt-2 h-2.5 overflow-hidden rounded-full bg-slate-100">
                        <div id="qc-bar" class="h-full w-full rounded-full bg-gradient-to-r from-indigo-500 to-violet-500 transition-none"></div>
                    </div>
                </div>
                <div class="space-y-4 px-5 py-5">
                    <div id="qc-body" class="space-y-3"></div>
                    <button id="qc-join" type="button" class="btn btn-primary w-full" style="display:none">Join game</button>
                    <p id="qc-msg" class="text-sm font-medium text-rose-600"></p>
                    <div id="qc-messages" class="hidden"></div>
                </div>
            </section>
        @endguest
    </div>

    @auth
    <style>
        @keyframes qc-pop { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
        #qc-body > * { animation: qc-pop .18s ease-out both; }
        #qc-body > *:nth-child(2) { animation-delay: .03s; }
        #qc-body > *:nth-child(3) { animation-delay: .06s; }
        #qc-body > *:nth-child(4) { animation-delay: .09s; }
        #qc-body > *:nth-child(5) { animation-delay: .12s; }
        #qc { user-select: none; -webkit-user-select: none; -webkit-touch-callout: none; }
        .qc-opt { transition: transform .12s ease, border-color .12s ease, background-color .12s ease, box-shadow .12s ease; }
        .qc-opt:not(:disabled):active { transform: scale(.98); }
        @media (prefers-reduced-motion: reduce) { #qc-body > * { animation: none; } .qc-opt { transition: none; } }
    </style>
    <script>
    (() => {
        const root = document.getElementById('qc');
        if (!root) return;
        const $ = (id) => document.getElementById(id);
        const status = $('qc-status'), statusIcon = $('qc-status-icon'), playersEl = $('qc-players'), timerBox = $('qc-timer'),
            timerLabel = $('qc-timer-label'), clock = $('qc-clock'), clockIcon = $('qc-clock-icon'), bar = $('qc-bar'),
            body = $('qc-body'), joinBtn = $('qc-join'), msg = $('qc-msg'), soundBtn = $('qc-sound');
        let primed = false, resultSoundedFor = -1, finishSounded = false, timeUpSoundedFor = -1, lastTick = '';
        let s = null, clockOffset = 0, bestRtt = Infinity, lastText = '', lastSecs = Infinity, phaseKey = '', deadline = 0, poll = null, shownKey = '', timeUp = false;
        const drafts = {};
        const picked = {};
        const leftQ = {};
        const LEFT_MESSAGE = 'You left the game during this question — 0 points for this one.';
        const LEAVE_BLUR_MS = 2000;
        const isLocked = () => timeUp || !!(s && leftQ[s.position]);

        ['contextmenu', 'copy', 'cut', 'selectstart', 'dragstart'].forEach(type => root.addEventListener(type, (e) => e.preventDefault()));

        const svg = (d, size = 20, extra = '') => '<svg xmlns="http://www.w3.org/2000/svg" width="' + size + '" height="' + size + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" ' + extra + '>' + d + '</svg>';
        const ICONS = {
            users: '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
            clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
            trophy: '<path d="M8 21h8M12 17v4M7 4h10v5a5 5 0 0 1-10 0V4z"/><path d="M17 5h3v2a3 3 0 0 1-3 3M7 5H4v2a3 3 0 0 0 3 3"/>',
            check: '<path d="M20 6 9 17l-5-5"/>',
            x: '<path d="M18 6 6 18M6 6l12 12"/>',
            bolt: '<path d="M13 2 3 14h9l-1 8 10-12h-9l1-8z"/>',
            hourglass: '<path d="M6 2h12M6 22h12M7 2v4a5 5 0 0 0 2 4l3 2-3 2a5 5 0 0 0-2 4v4M17 2v4a5 5 0 0 1-2 4l-3 2 3 2a5 5 0 0 1 2 4v4"/>',
            door: '<path d="M4 21V4a1 1 0 0 1 1-1h9v18M14 21h6M10 12h.01"/><path d="m14 3 5 2v14"/>',
            lock: '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
            crown: '<path d="m3 8 4 4 5-7 5 7 4-4-2 11H5L3 8z"/>',
            headphones: '<path d="M3 18v-6a9 9 0 0 1 18 0v6"/><path d="M21 19a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3zM3 19a2 2 0 0 0 2 2h1a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2H3z"/>',
            speaker: '<path d="M11 5 6 9H3v6h3l5 4V5z"/><path d="M15.5 8.5a5 5 0 0 1 0 7M18.5 5.5a9 9 0 0 1 0 13"/>',
            speakerOff: '<path d="M11 5 6 9H3v6h3l5 4V5z"/><path d="m22 9-6 6M16 9l6 6"/>',
            sparkle: '<path d="M12 3v4M12 17v4M3 12h4M17 12h4M6 6l2.5 2.5M15.5 15.5 18 18M18 6l-2.5 2.5M8.5 15.5 6 18"/>',
            bell: '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
            megaphone: '<path d="m3 11 18-5v12L3 14v-3z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/>',
            book: '<path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1 0-5H20"/><path d="M12 6v6M9 9h6"/>',
            quote: '<path d="M3 21c3 0 7-1 7-8V5c0-1.25-.76-2-2-2H4c-1.25 0-2 .75-2 2v6c0 1.25.75 2 2 2h3c0 4-2 6-4 6z"/><path d="M15 21c3 0 7-1 7-8V5c0-1.25-.76-2-2-2h-4c-1.25 0-2 .75-2 2v6c0 1.25.75 2 2 2h3c0 4-2 6-4 6z"/>',
            warning: '<path d="m21.73 18-8-14a2 2 0 0 0-3.46 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3z"/><path d="M12 9v4M12 17h.01"/>',
            person: '<circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/>',
            bang: '<path d="M12 5v9M12 19h.01"/>',
        };
        const icon = (n, size, extra) => svg(ICONS[n], size, extra);

        const el = (tag, text, cls) => { const e = document.createElement(tag); if (text !== undefined) e.textContent = text; if (cls) e.className = cls; return e; };
        const withIcon = (tag, name, size, cls) => { const e = el(tag, undefined, cls); const i = el('span'); i.innerHTML = icon(name, size); i.className = 'shrink-0'; e.append(i); return e; };
        const fmt = (ms) => {
            const t = Math.max(0, Math.ceil(ms / 1000));
            const d = Math.floor(t / 86400), h = Math.floor(t % 86400 / 3600), m = Math.floor(t % 3600 / 60);
            const two = (n) => String(n).padStart(2, '0');
            if (d > 0) return d + 'd ' + two(h) + ':' + two(m) + ':' + two(t % 60);
            if (h > 0) return h + ':' + two(m) + ':' + two(t % 60);
            return m + ':' + two(t % 60);
        };
        const headers = { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': root.dataset.csrf };
        const LETTERS = ['A', 'B', 'C', 'D', 'E', 'F'];

        const FADE_IN_MS = 2500, FADE_OUT_MS = 6000, FADE_OUT_END_MS = 4000;
        let endAudio = null, endPlayed = false;
        let audio = null, audioUrl = '', audioStartedAt = 0, musicMuted = localStorage.getItem('qc-music-muted') === '1';
        const musicBtn = el('button', undefined, 'btn btn-secondary w-full');
        musicBtn.type = 'button';
        musicBtn.style.animation = 'none';

        function paintSoundBtn() {
            soundBtn.innerHTML = icon(musicMuted ? 'speakerOff' : 'speaker', 18);
            soundBtn.setAttribute('aria-label', musicMuted ? 'Unmute sound' : 'Mute sound');
            soundBtn.setAttribute('aria-pressed', musicMuted ? 'true' : 'false');
        }

        function setMuted(value) {
            musicMuted = value;
            localStorage.setItem('qc-music-muted', value ? '1' : '0');
            if (audio) audio.muted = value;
            if (endAudio) endAudio.muted = value;
            paintMusicBtn();
        }

        function paintMusicBtn() {
            paintSoundBtn();
            const started = audio !== null && !audio.paused;
            const name = started && !musicMuted ? 'speaker' : 'speakerOff';
            const text = !started ? 'Enable music' : (musicMuted ? 'Unmute music' : 'Mute music');
            musicBtn.innerHTML = '<span class="shrink-0">' + icon(name, 18) + '</span><span>' + text + '</span>';
            musicBtn.style.gap = '.5rem';
        }

        function stopMusic() {
            if (!audio) return;
            audio.pause();
            audio.removeAttribute('src');
            audio.load();
            audio = null;
            audioUrl = '';
            paintMusicBtn();
        }

        function musicVolume() {
            const remaining = deadline - performance.now();
            const fadeIn = Math.min(1, (performance.now() - audioStartedAt) / FADE_IN_MS);
            const fadeOut = Math.max(0, Math.min(1, (remaining - FADE_OUT_END_MS) / FADE_OUT_MS));
            return Math.max(0, Math.min(1, fadeIn * fadeOut));
        }

        async function startMusic() {
            const url = s && s.state === 'lobby' && s.session ? s.session.music_url : null;
            if (!url) return;
            if (!audio || audioUrl !== url) {
                stopMusic();
                audio = new Audio();
                audio.preload = 'auto';
                audio.loop = true;
                audio.src = url;
                audioUrl = url;
            }
            audio.muted = musicMuted;
            audio.volume = 0;
            audioStartedAt = performance.now();
            try {
                audio.currentTime = 0;
                await audio.play();
            } catch (e) {
                stopMusic();
            }
            paintMusicBtn();
        }

        musicBtn.onclick = () => {
            if (audio && !audio.paused) {
                setMuted(!musicMuted);
            } else {
                setMuted(false);
                startMusic();
            }
        };
        soundBtn.onclick = () => setMuted(!musicMuted);

        let ac = null;
        function unlockAudio() {
            try {
                if (!ac) { const C = window.AudioContext || window.webkitAudioContext; if (!C) return; ac = new C(); }
                if (ac.state === 'suspended') ac.resume();
            } catch (e) {}
        }
        document.addEventListener('pointerdown', unlockAudio, { capture: true });

        let wakeLock = null, keepAwakeWanted = true;
        async function keepAwake() {
            if (!keepAwakeWanted || wakeLock || !('wakeLock' in navigator) || document.visibilityState !== 'visible') return;
            try {
                wakeLock = await navigator.wakeLock.request('screen');
                wakeLock.addEventListener('release', () => { wakeLock = null; });
            } catch (e) { wakeLock = null; }
        }
        function releaseAwake() {
            keepAwakeWanted = false;
            if (wakeLock) { wakeLock.release().catch(() => {}); wakeLock = null; }
        }
        document.addEventListener('pointerdown', keepAwake, { capture: true });
        document.addEventListener('visibilitychange', keepAwake);

        let blurTimer = null;
        function canLeave() {
            return !!s && s.state === 'question' && s.joined && !timeUp && (picked[s.position] === undefined || picked[s.position] === null) && !leftQ[s.position];
        }
        function postLeave(position) {
            try { fetch(root.dataset.leaveUrl, { method: 'POST', keepalive: true, headers, body: JSON.stringify({ position }) }).catch(() => {}); } catch (e) {}
        }
        function markLeft() {
            if (!canLeave()) return;
            const position = s.position;
            leftQ[position] = true;
            postLeave(position);
            shownKey = ''; render();
        }
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'hidden') markLeft();
            else if (s && s.state === 'question' && leftQ[s.position] && !s.my_left) postLeave(s.position);
        });
        window.addEventListener('blur', () => { clearTimeout(blurTimer); blurTimer = setTimeout(markLeft, LEAVE_BLUR_MS); });
        window.addEventListener('focus', () => clearTimeout(blurTimer));

        function note(freq, at, dur, type = 'sine', vol = 0.12) {
            const t = ac.currentTime + at;
            const o = ac.createOscillator(), g = ac.createGain();
            o.type = type;
            o.frequency.setValueAtTime(freq, t);
            g.gain.setValueAtTime(0.0001, t);
            g.gain.exponentialRampToValueAtTime(vol, t + 0.01);
            g.gain.exponentialRampToValueAtTime(0.0001, t + dur);
            o.connect(g); g.connect(ac.destination);
            o.start(t); o.stop(t + dur + 0.05);
        }
        const SFX = {
            tap: () => note(660, 0, 0.09, 'triangle'),
            question: () => { note(392, 0, 0.12, 'sine', 0.1); note(587, 0.08, 0.16, 'sine', 0.1); },
            tick: () => note(880, 0, 0.05, 'square', 0.05),
            beep: () => note(520, 0, 0.12, 'sine', 0.12),
            timeup: () => note(150, 0, 0.35, 'sawtooth', 0.09),
            correct: () => { note(784, 0, 0.14, 'sine'); note(1047, 0.12, 0.28, 'sine'); },
            wrong: () => { note(260, 0, 0.14, 'triangle', 0.14); note(190, 0.13, 0.3, 'triangle', 0.14); },
            none: () => note(300, 0, 0.2, 'sine', 0.08),
            fanfare: () => { [523, 659, 784, 1047].forEach((f, i) => note(f, i * 0.12, 0.25, 'triangle', 0.12)); },
            win: () => { note(1047, 0.5, 0.2, 'triangle', 0.12); note(1319, 0.65, 0.2, 'triangle', 0.12); note(1568, 0.8, 0.45, 'triangle', 0.12); },
        };
        function sfx(name) {
            if (musicMuted || !ac || ac.state !== 'running') return;
            try { SFX[name](); } catch (e) {}
        }

        function playEndMusic() {
            const url = s && s.state === 'finished' && s.session ? s.session.end_music_url : null;
            if (!url || endPlayed) return;
            endPlayed = true;
            setTimeout(() => {
                endAudio = new Audio(url);
                endAudio.muted = musicMuted;
                endAudio.play().catch(() => {});
            }, 1500);
        }

        function musicTick(now) {
            if (!audio || audio.paused) return;
            if (!s || s.state !== 'lobby') { stopMusic(); return; }
            audio.volume = musicVolume();
        }

        async function load() {
            clearTimeout(poll);
            let rtt = 0;
            try {
                const sentAt = Date.now();
                const r = await fetch(root.dataset.stateUrl, { headers });
                if (r.status === 429) { poll = setTimeout(load, 5000); return; }
                s = await r.json();
                const receivedAt = Date.now();
                rtt = receivedAt - sentAt;
                if (s.server_ms && rtt <= bestRtt) { bestRtt = rtt; clockOffset = s.server_ms - (sentAt + receivedAt) / 2; }
            } catch (e) { poll = setTimeout(load, 5000); return; }
            const nextDeadline = performance.now() + (s.ends_at_ms ? s.ends_at_ms - (Date.now() + clockOffset) : (s.remaining_ms || 0));
            const nextKey = s.state + ':' + s.position;
            const phaseChanged = nextKey !== phaseKey;
            primed = phaseKey !== '';
            if (phaseChanged && primed && s.state === 'question' && s.joined) sfx('question');
            if (nextKey !== phaseKey || Math.abs(nextDeadline - deadline) > 250) {
                phaseKey = nextKey;
                deadline = nextDeadline;
                lastSecs = Infinity;
            }
            if (s.state !== 'lobby') stopMusic();
            if (s.messages_elapsed_ms !== undefined) messagesStartedAt = performance.now() - s.messages_elapsed_ms - rtt / 2;
            playEndMusic();
            timeUp = s.state === 'question' && (s.remaining_ms || 0) <= 0;
            const isOrder = s.question && (['order', 'pick_all', 'match'].includes(s.question.type));
            if (s.state === 'question') { if (isOrder && Array.isArray(s.my_order)) picked[s.position] = s.my_order; else if (!isOrder && s.my_choice !== undefined && s.my_choice !== null) picked[s.position] = s.my_choice; }
            if (s.state === 'question' && s.my_left) leftQ[s.position] = true;
            if (s.state === 'results' && s.my_answer) picked[s.position] = isOrder ? s.my_answer.order : s.my_answer.choice;
            if (s.state === 'results' && s.revealed && resultSoundedFor !== s.position) {
                resultSoundedFor = s.position;
                if (primed && s.joined) sfx(s.my_answer ? (s.my_answer.points > 0 ? 'correct' : 'wrong') : 'none');
            }
            if (s.state === 'finished' && s.revealed && !finishSounded) {
                finishSounded = true;
                if (primed && s.joined) { sfx('fanfare'); if (s.me && s.me.rank <= 3) sfx('win'); }
            }
            render();
            schedule();
        }

        function schedule() {
            if (s.state === 'none') { poll = setTimeout(load, 30000); return; }
            if (s.state === 'finished' && s.revealed !== false) { releaseAwake(); return; }
            if ((s.state === 'results' || s.state === 'finished') && s.revealed === false) { poll = setTimeout(load, s.retry_ms || 1000); return; }
            if (s.state === 'waiting' || s.state === 'lobby') { poll = setTimeout(load, Math.min(5000, Math.max(500, deadline - performance.now() + 300))); return; }
            poll = setTimeout(load, Math.max(300, deadline - performance.now() + 250));
        }

        function resultsEnd() { return deadline - (s.grace_ms || 0); }

        function tick() {
            if (!s) return;
            const now = performance.now();
            musicTick(now);
            updateMessageCard(now);
            let left = 0, total = 0, label = '', on = true;
            if (s.state === 'question' && s.joined) { left = deadline - now; if (timeUp && left > 1000) { timeUp = false; shownKey = ''; render(); } total = s.question_ms; label = 'Time left'; if (left <= 0 && !timeUp) { timeUp = true; lockTimeUp(); } }
            else if (s.state === 'question') { left = deadline - now; total = s.question_ms; label = 'Question ends in'; }
            else if (s.state === 'results') { left = resultsEnd() - now; total = s.pause_ms; label = s.position >= s.total ? 'Final results in' : 'Next question in'; }
            else if (s.state === 'lobby') { left = deadline - now; label = 'Game starts in'; }
            else if (s.state === 'waiting') { left = deadline - now; label = 'Lobby opens in'; }
            else on = false;
            timerBox.classList.toggle('hidden', !on);
            if (!on) return;
            timerLabel.textContent = label;
            const secs = Math.max(0, Math.ceil(left / 1000));
            const tickKey = phaseKey + ':' + secs;
            if (tickKey !== lastTick) {
                lastTick = tickKey;
                const answered = picked[s.position] !== undefined && picked[s.position] !== null;
                if (s.state === 'question' && s.joined && !answered && !leftQ[s.position] && secs >= 1 && secs <= 5) sfx('tick');
                else if (s.state === 'lobby' && s.joined && secs >= 1 && secs <= 3) sfx('beep');
            }
            lastSecs = Math.min(lastSecs, secs);
            const text = fmt(lastSecs * 1000);
            if (text !== lastText) { lastText = text; clock.textContent = text; }
            if (total > 0) { bar.parentElement.classList.remove('hidden'); bar.style.width = Math.max(0, Math.min(100, left / total * 100)) + '%'; bar.classList.toggle('from-rose-500', left < 10000 && s.state === 'question'); bar.classList.toggle('to-orange-500', left < 10000 && s.state === 'question'); }
            else bar.parentElement.classList.add('hidden');
        }

        function lockTimeUp() {
            body.querySelectorAll('button.qc-opt').forEach(b => b.disabled = true);
            if (leftQ[s.position]) return;
            if (!picked[s.position] && picked[s.position] !== 0) {
                if (timeUpSoundedFor !== s.position) { timeUpSoundedFor = s.position; sfx('timeup'); }
                status.textContent = "Time's up";
                if (!body.querySelector('[data-timeup]')) { const n = withIcon('p', 'hourglass', 18, 'flex items-center gap-2 text-sm font-semibold text-amber-600'); n.dataset.timeup = '1'; n.append(el('span', "Time's up — counting answers…")); body.append(n); }
            }
        }

        const GET_READY_MS = 30000;
        const MESSAGE_STYLES = {
            alert: 'border-amber-300 bg-amber-50 text-amber-900',
            announcement: 'border-indigo-300 bg-indigo-50 text-indigo-900',
            verse: 'border-emerald-300 bg-emerald-50 text-emerald-900',
            quote: 'border-slate-300 bg-slate-50 text-slate-800',
            warning: 'border-rose-300 bg-rose-50 text-rose-800',
        };
        const MESSAGE_ICONS = { alert: 'bell', announcement: 'megaphone', verse: 'book', quote: 'quote', warning: 'warning' };
        const MESSAGE_CARD_CLASS = 'flex min-h-[10rem] flex-col rounded-2xl border-2 px-4 py-3 text-center transition-opacity duration-300 ';
        const messageSlot = $('qc-messages'), messageCard = el('div', undefined, MESSAGE_CARD_CLASS);
        messageCard.setAttribute('aria-live', 'polite');
        messageSlot.append(messageCard);
        let messagesStartedAt = 0, messageShown = '';

        function paintMessageCard(m, index, count) {
            messageCard.className = MESSAGE_CARD_CLASS + (MESSAGE_STYLES[m.type] || MESSAGE_STYLES.announcement);
            const label = withIcon('p', MESSAGE_ICONS[m.type] || 'megaphone', 22, 'flex shrink-0 justify-center opacity-80');
            label.setAttribute('role', 'img');
            label.setAttribute('aria-label', m.label);
            const text = el('p', m.body, 'whitespace-pre-line text-base font-semibold leading-snug');
            const content = el('div', undefined, 'my-2 flex flex-1 flex-col justify-center');
            content.append(text);
            if (m.reference) content.append(el('p', m.reference, 'mt-1 text-sm font-medium opacity-80'));
            const parts = [label, content];
            if (count > 1) {
                const dots = el('div', undefined, 'flex shrink-0 justify-center gap-1.5');
                for (let i = 0; i < count; i++) dots.append(el('span', undefined, 'h-1.5 w-1.5 rounded-full bg-current ' + (i === index ? 'opacity-80' : 'opacity-25')));
                parts.push(dots);
            }
            messageCard.replaceChildren(...parts);
        }

        function updateMessageCard(now) {
            if (!s || (s.state !== 'waiting' && s.state !== 'lobby')) { messageShown = ''; messageSlot.classList.add('hidden'); return; }
            const list = s.lobby_messages || [];
            let key = '', paint = null;
            if (s.state === 'lobby' && deadline - now <= GET_READY_MS) {
                key = 'ready';
                paint = () => paintMessageCard({ type: 'announcement', label: 'Get ready!', body: 'The game is about to start. Keep this screen open.' }, 0, 1);
            } else if (list.length && s.message_ms) {
                const index = Math.floor(Math.max(0, now - messagesStartedAt) / s.message_ms) % list.length;
                key = index + ':' + list[index].body;
                paint = () => paintMessageCard(list[index], index, list.length);
            }
            messageSlot.classList.toggle('hidden', !paint);
            if (key === messageShown) return;
            const first = messageShown === '';
            messageShown = key;
            if (!paint) return;
            if (first) { paint(); messageCard.style.opacity = '1'; return; }
            messageCard.style.opacity = '0';
            setTimeout(() => { if (messageShown === key) { paint(); messageCard.style.opacity = '1'; } }, 300);
        }

        function setStatus(text, ic) { status.textContent = text; statusIcon.innerHTML = icon(ic || 'sparkle', 18); }

        function medal(rank) {
            const c = ['bg-amber-400 text-amber-950', 'bg-slate-300 text-slate-800', 'bg-orange-300 text-orange-950'][rank - 1] || 'bg-slate-100 text-slate-600';
            const m = el('span', undefined, 'flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-sm font-extrabold ' + c);
            if (rank === 1) m.innerHTML = icon('crown', 16); else m.textContent = String(rank);
            return m;
        }

        function finalBoard(rows, me) {
            const empty = !(rows || []).length;
            const wrap = board(rows, me, 'Final standings', empty ? @js('No scores above '.\App\Models\QuizClashSession::FINAL_BOARD_ABOVE_SCORE.' this time') : '');
            if (!empty) wrap.append(el('p', @js('Top '.\App\Models\QuizClashSession::FINAL_BOARD_LIMIT.' players above '.\App\Models\QuizClashSession::FINAL_BOARD_ABOVE_SCORE.' points'), 'pt-1 text-center text-xs text-slate-500'));
            return wrap;
        }

        function board(rows, me, title, emptyText) {
            const wrap = el('div', undefined, 'space-y-2');
            wrap.append(withIcon('h3', 'trophy', 18, 'flex items-center gap-2 text-sm font-extrabold uppercase tracking-wide text-slate-500'));
            wrap.firstChild.append(el('span', title || 'Leaderboard'));
            (rows || []).forEach(r => {
                const mine = me && r.rank === me.rank;
                const row = el('div', undefined, 'flex items-center gap-3 rounded-xl border px-3 py-2 ' + (mine ? 'border-indigo-400 bg-indigo-50 ring-1 ring-indigo-300' : 'border-slate-100 bg-slate-50'));
                row.append(medal(r.rank), el('span', r.name + (mine ? ' (you)' : ''), 'min-w-0 flex-1 truncate text-base font-semibold text-slate-800'), el('span', String(r.score), 'font-display text-xl font-extrabold tabular-nums text-slate-900'));
                wrap.append(row);
            });
            if (emptyText) wrap.append(el('p', emptyText, 'py-4 text-center text-slate-500'));
            if (me && !(rows || []).some(r => r.rank === me.rank)) {
                const last = (rows || []).length ? rows[rows.length - 1].rank : 0;
                if (!emptyText && me.rank > last + 1) wrap.append(el('div', '⋯', 'text-center text-lg font-extrabold leading-none text-slate-400'));
                const row = el('div', undefined, 'flex items-center gap-3 rounded-xl border border-indigo-400 bg-indigo-50 px-3 py-2 ring-1 ring-indigo-300');
                row.append(medal(me.rank), el('span', (me.name || 'You') + ' (you)', 'min-w-0 flex-1 truncate text-base font-semibold text-slate-800'), el('span', String(me.score), 'font-display text-xl font-extrabold tabular-nums text-slate-900'));
                wrap.append(row);
            }
            return wrap;
        }

        function orderRow(n, text, cls, badge, mark) {
            const row = el('div', undefined, 'flex w-full items-center gap-3 rounded-2xl border-2 px-3 py-3 text-left font-semibold ' + cls);
            row.append(el('span', n, 'flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-sm font-extrabold ' + badge), el('span', text, 'min-w-0 flex-1'));
            if (mark) { const t = el('span'); t.className = 'shrink-0'; t.innerHTML = icon(mark, 22); row.append(t); }
            return row;
        }

        function orderPicker(q, mode) {
            const wrap = el('div', undefined, 'grid gap-2.5');
            const items = q.items || [];
            const textOf = i => { const it = items.find(x => x.index === i); return it ? it.text : ''; };
            const sent = picked[s.position];
            if (mode === 'results') {
                const correct = (s.reveal && s.reveal.correct_order) || [];
                wrap.append(el('p', 'Correct order', 'text-xs font-extrabold uppercase tracking-wide text-emerald-700'));
                correct.forEach((idx, n) => wrap.append(orderRow(String(n + 1), textOf(idx), 'border-emerald-500 bg-emerald-50 text-emerald-950', 'bg-emerald-500 text-white')));
                if (Array.isArray(sent) && sent.join() !== correct.join()) {
                    wrap.append(el('p', 'Your order', 'pt-2 text-xs font-extrabold uppercase tracking-wide text-slate-500'));
                    sent.forEach((idx, n) => {
                        const right = correct[n] === idx;
                        wrap.append(orderRow(String(n + 1), textOf(idx), right ? 'border-emerald-300 bg-white text-slate-700' : 'border-rose-400 bg-rose-50 text-rose-950', right ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-500 text-white', right ? 'check' : 'x'));
                    });
                }
                return wrap;
            }
            if (Array.isArray(sent)) {
                sent.forEach((idx, n) => wrap.append(orderRow(String(n + 1), textOf(idx), 'border-indigo-600 bg-indigo-50 text-indigo-950', 'bg-indigo-600 text-white')));
                return wrap;
            }
            const draft = drafts[s.position] || (drafts[s.position] = []);
            wrap.append(el('p', 'Tap the items in the right order, first to last.', 'text-sm text-slate-500'));
            items.forEach(it => {
                const at = draft.indexOf(it.index);
                const on = at !== -1;
                const b = el('button', undefined, 'qc-opt flex w-full items-center gap-3 rounded-2xl border-2 px-3 py-3 text-left font-semibold disabled:cursor-default ' + (on ? 'border-indigo-600 bg-indigo-50 text-indigo-950' : 'border-slate-400 bg-white text-slate-800 hover:border-indigo-400 hover:bg-indigo-50'));
                b.type = 'button';
                b.disabled = on || isLocked();
                b.append(el('span', on ? String(at + 1) : '', 'flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-sm font-extrabold ' + (on ? 'bg-indigo-600 text-white' : 'border-2 border-dashed border-slate-300')), el('span', it.text, 'min-w-0 flex-1'));
                b.onclick = () => { if (isLocked() || draft.includes(it.index)) return; draft.push(it.index); sfx('tap'); shownKey = ''; render(); };
                wrap.append(b);
            });
            const bar = el('div', undefined, 'flex gap-2 pt-1');
            const undo = el('button', 'Undo', 'qc-opt btn btn-secondary flex-1 disabled:opacity-50');
            undo.type = 'button';
            undo.disabled = draft.length === 0 || isLocked();
            undo.onclick = () => { draft.pop(); shownKey = ''; render(); };
            const submit = el('button', 'Submit order', 'qc-opt btn btn-primary flex-[2] disabled:opacity-50');
            submit.type = 'button';
            submit.disabled = draft.length !== items.length || isLocked();
            submit.onclick = () => send(s.position, draft.slice());
            bar.append(undo, submit);
            wrap.append(bar);
            return wrap;
        }

        const PICK_MARKS = {
            pick: { label: 'Your pick', icon: 'person', stroke: 2.5, cls: 'qc-pick bg-slate-800 text-white' },
            missed: { label: 'Missed', icon: 'bang', stroke: 3, cls: 'bg-amber-200 text-amber-800' },
        };

        function pickMark(name, small) {
            const m = PICK_MARKS[name];
            const e = el('span', undefined, 'flex shrink-0 items-center justify-center rounded-full ' + (small ? 'h-5 w-5 ' : 'h-7 w-7 ') + m.cls);
            e.innerHTML = icon(m.icon, small ? 12 : 17, 'style="stroke-width:' + m.stroke + '"');
            if (small) e.setAttribute('aria-hidden', 'true');
            else { e.setAttribute('role', 'img'); e.setAttribute('aria-label', m.label); }
            return e;
        }

        function pickAllPicker(q, mode) {
            const wrap = el('div', undefined, 'grid gap-2.5');
            const sent = Array.isArray(picked[s.position]) ? picked[s.position] : null;
            const results = mode === 'results';
            const correct = (results && s.reveal && s.reveal.correct_indexes) || [];
            const draft = drafts[s.position] || (drafts[s.position] = []);
            const ticked = sent || draft;
            if (!results && !sent) wrap.append(el('p', 'Select all that apply, then submit.', 'text-slate-500'));
            const marks = new Set();
            q.options.forEach((opt, i) => {
                const on = ticked.includes(i);
                const isCorrect = results && correct.includes(i);
                const isWrong = results && on && !isCorrect;
                const missed = results && !on && isCorrect && sent !== null;
                let cls = 'border-slate-400 bg-white text-slate-800 hover:border-indigo-400 hover:bg-indigo-50';
                let badge = 'border-2 border-slate-300 bg-white text-slate-400';
                if (results) cls = 'border-slate-200 bg-white text-slate-500 opacity-70';
                if (on && !results) { cls = 'border-indigo-600 bg-indigo-50 text-indigo-950 ring-2 ring-indigo-500'; badge = 'bg-indigo-600 text-white'; }
                if (isCorrect) { cls = 'border-emerald-500 bg-emerald-50 text-emerald-950 ring-2 ring-emerald-400 opacity-100'; badge = 'bg-emerald-500 text-white'; }
                if (isWrong) { cls = 'border-rose-500 bg-rose-50 text-rose-950 ring-2 ring-rose-300 opacity-100'; badge = 'bg-rose-500 text-white'; }
                const b = el('button', undefined, 'qc-opt flex w-full items-center gap-3 rounded-2xl border-2 px-3 py-3 text-left font-semibold disabled:cursor-default ' + cls);
                b.type = 'button';
                b.disabled = results || sent !== null || isLocked();
                b.setAttribute('aria-pressed', on ? 'true' : 'false');
                const box = el('span', undefined, 'flex h-8 w-8 shrink-0 items-center justify-center rounded-lg ' + badge);
                if (on || isCorrect) box.innerHTML = icon(isWrong ? 'x' : 'check', 18, 'style="stroke-width:3"');
                b.append(box, el('span', opt, 'min-w-0 flex-1'));
                const mark = missed ? 'missed' : (results && on ? 'pick' : null);
                if (mark) { marks.add(mark); b.append(pickMark(mark)); }
                b.onclick = () => {
                    if (results || sent !== null || isLocked()) return;
                    const at = draft.indexOf(i);
                    if (at === -1) draft.push(i); else draft.splice(at, 1);
                    sfx('tap'); shownKey = ''; render();
                };
                wrap.append(b);
            });
            if (marks.size > 0) {
                const legend = el('div', undefined, 'flex items-center gap-5 text-sm font-medium text-slate-600');
                Object.keys(PICK_MARKS).filter(name => marks.has(name)).forEach(name => {
                    const item = el('span', undefined, 'flex items-center gap-1.5');
                    item.append(pickMark(name, true), el('span', PICK_MARKS[name].label));
                    legend.append(item);
                });
                wrap.append(legend);
            }
            if (!results && !sent) {
                const submit = el('button', 'Submit answer', 'qc-opt btn btn-primary w-full disabled:opacity-50');
                submit.type = 'button';
                submit.disabled = draft.length === 0 || isLocked();
                submit.onclick = () => send(s.position, draft.slice().sort((a, b) => a - b));
                wrap.append(submit);
            }
            return wrap;
        }

        function matchResults(q, items, sent) {
            const wrap = el('div', undefined, 'grid gap-2.5');
            const correct = (s.reveal && s.reveal.correct_matches) || [];
            const textOf = place => { const it = items.find(x => x.index === place); return it ? it.text : ''; };
            wrap.append(el('p', 'Correct matches', 'text-xs font-extrabold uppercase tracking-wide text-emerald-700'));
            q.options.forEach((left, i) => {
                const right = !sent || sent[i] === correct[i];
                const row = el('div', undefined, 'flex w-full items-start gap-3 rounded-2xl border-2 px-3 py-3 ' + (right ? 'border-emerald-500 bg-emerald-50' : 'border-rose-400 bg-white'));
                const badge = el('span', undefined, 'flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-white ' + (right ? 'bg-emerald-500' : 'bg-rose-500'));
                badge.innerHTML = icon(right ? 'check' : 'x', 18, 'style="stroke-width:3"');
                badge.setAttribute('role', 'img');
                badge.setAttribute('aria-label', !sent ? 'Correct match' : (right ? 'You matched this' : 'You missed this'));
                const text = el('div', undefined, 'qc-wrap min-w-0 flex-1');
                text.append(el('p', left, 'text-sm text-slate-500'), el('p', textOf(correct[i]), 'font-bold ' + (right ? 'text-emerald-950' : 'text-slate-900')));
                if (!right) text.append(el('p', 'You chose: ' + textOf(sent[i]), 'mt-1 text-sm font-medium text-rose-700'));
                row.append(badge, text);
                wrap.append(row);
            });
            return wrap;
        }

        /** One left item at a time, so long phrases and Tamil text get the full width. */
        function matchPicker(q, mode) {
            const items = q.items || [];
            const sent = Array.isArray(picked[s.position]) ? picked[s.position] : null;
            if (mode === 'results') return matchResults(q, items, sent);

            const draft = drafts[s.position] || (drafts[s.position] = { picks: q.options.map(() => null), active: 0 });
            const picks = sent || draft.picks;
            const active = sent ? null : draft.active;
            const redraw = () => { sfx('tap'); shownKey = ''; render(); };
            const wrap = el('div', undefined, 'grid gap-2.5');

            const card = el('div', undefined, 'rounded-2xl bg-indigo-50 p-3');
            const tabs = el('div', undefined, 'mb-3 flex gap-2');
            q.options.forEach((left, i) => {
                const on = active === i;
                const done = picks[i] !== null;
                const t = el('button', String(i + 1), 'qc-opt flex h-11 w-11 items-center justify-center rounded-xl text-base font-extrabold disabled:cursor-default ' + (on ? 'qc-tab-on' : (done ? 'qc-pair-badge qc-pair-' + i : 'bg-white text-slate-500')));
                t.type = 'button';
                t.disabled = sent !== null || isLocked();
                t.setAttribute('aria-label', 'Item ' + (i + 1) + ': ' + left + (done ? ', matched' : ''));
                if (on) t.setAttribute('aria-current', 'true');
                t.onclick = () => { if (isLocked()) return; draft.active = i; redraw(); };
                tabs.append(t);
            });
            card.append(tabs);
            if (active !== null) card.append(el('p', 'Find the match for', 'text-xs font-extrabold uppercase tracking-wide text-indigo-700'), el('p', q.options[active], 'qc-wrap text-xl font-extrabold leading-snug text-slate-900'));
            else {
                card.append(el('p', 'All ' + q.options.length + ' matched', 'text-xs font-extrabold uppercase tracking-wide text-indigo-700'));
                if (!sent) card.append(el('p', 'Tap an answer to change it, or submit.', 'text-slate-700'));
            }
            card.setAttribute('aria-live', 'polite');
            wrap.append(card);

            items.forEach(it => {
                const owner = picks.indexOf(it.index);
                const used = owner !== -1;
                const b = el('button', undefined, 'qc-opt flex min-h-14 w-full items-center gap-3 rounded-2xl border-2 px-3 py-2.5 text-left font-semibold disabled:cursor-default ' + (used ? 'qc-pair-row qc-pair-' + owner : 'border-slate-400 bg-white text-slate-800 hover:border-indigo-400'));
                b.type = 'button';
                b.disabled = sent !== null || isLocked();
                const text = el('span', undefined, 'qc-wrap min-w-0 flex-1');
                if (used) text.append(el('span', q.options[owner], 'qc-pair-name block text-sm font-bold'));
                text.append(el('span', it.text, 'block'));
                b.append(el('span', used ? String(owner + 1) : '', 'flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-sm font-extrabold ' + (used ? 'qc-pair-badge' : 'border-2 border-dashed border-slate-300')), text);
                b.onclick = () => {
                    if (isLocked()) return;
                    if (used) { draft.picks[owner] = null; draft.active = owner; }
                    else {
                        if (draft.active === null) return;
                        draft.picks[draft.active] = it.index;
                        const next = draft.picks.indexOf(null);
                        draft.active = next === -1 ? null : next;
                    }
                    redraw();
                };
                wrap.append(b);
            });

            if (!sent) {
                const submit = el('button', 'Submit matches', 'qc-opt btn btn-primary w-full disabled:opacity-50');
                submit.type = 'button';
                submit.disabled = draft.picks.includes(null) || isLocked();
                submit.onclick = () => send(s.position, draft.picks.slice());
                wrap.append(submit);
            }
            return wrap;
        }

        function options(q, mode) {
            if (q.type === 'order') return orderPicker(q, mode);
            if (q.type === 'pick_all') return pickAllPicker(q, mode);
            if (q.type === 'match') return matchPicker(q, mode);
            const tf = q.type === 'true_false';
            const wrap = el('div', undefined, tf ? 'grid grid-cols-2 gap-2.5' : 'grid gap-2.5');
            const chosen = picked[s.position];
            const hasChoice = chosen !== undefined && chosen !== null;
            q.options.forEach((opt, i) => {
                const isChosen = hasChoice && chosen === i;
                const isCorrect = mode === 'results' && s.reveal && s.reveal.correct_index === i;
                const isWrong = mode === 'results' && isChosen && !isCorrect;
                let cls = 'border-slate-400 bg-white text-slate-800 hover:border-indigo-400 hover:bg-indigo-50';
                let badge = 'qc-badge bg-slate-200 text-slate-600';
                if (mode === 'results') { cls = 'border-slate-400 bg-white text-slate-500 opacity-70'; }
                if (isChosen && mode === 'question') { cls = 'border-indigo-600 bg-indigo-50 text-indigo-950 ring-2 ring-indigo-500 shadow-md'; badge = 'bg-indigo-600 text-white'; }
                if (isCorrect) { cls = 'border-emerald-500 bg-emerald-50 text-emerald-950 ring-2 ring-emerald-400 opacity-100'; badge = 'bg-emerald-500 text-white'; }
                if (isWrong) { cls = 'border-rose-500 bg-rose-50 text-rose-950 ring-2 ring-rose-300 opacity-100'; badge = 'bg-rose-500 text-white'; }
                const b = el('button', undefined, 'qc-opt flex w-full items-center gap-3 rounded-2xl border-2 px-3 py-3 text-left font-semibold disabled:cursor-default ' + cls);
                b.type = 'button';
                b.disabled = mode === 'results' || hasChoice || isLocked();
                if (isChosen && mode === 'question') b.setAttribute('aria-pressed', 'true');
                if (tf) { b.classList.add('justify-center', 'py-4', 'text-lg'); b.append(el('span', opt)); }
                else b.append(el('span', LETTERS[i] || String(i + 1), 'flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-sm font-extrabold ' + badge), el('span', opt, 'min-w-0 flex-1'));
                if (isCorrect || isWrong || (isChosen && mode === 'question')) { const t = el('span'); t.className = 'shrink-0'; t.innerHTML = icon(isWrong ? 'x' : 'check', 22); b.append(t); }
                if (mode === 'question') b.onclick = () => send(s.position, i);
                wrap.append(b);
            });
            return wrap;
        }

        function render() {
            msg.textContent = '';
            joinBtn.style.display = s.can_join ? '' : 'none';
            updateMessageCard(performance.now());
            if (s.players !== undefined && s.state !== 'none') {
                playersEl.innerHTML = icon('users', 16);
                playersEl.append(document.createTextNode(String(s.players)));
                playersEl.title = s.players + (s.players === 1 ? ' player joined' : ' players joined');
                playersEl.classList.remove('hidden'); playersEl.classList.add('flex');
            } else { playersEl.classList.add('hidden'); playersEl.classList.remove('flex'); }

            const chosen = picked[s.position];
            const key = [s.state, s.position, s.revealed, s.joined, JSON.stringify(chosen), JSON.stringify(drafts[s.position] || []), timeUp, !!leftQ[s.position], !!s.my_left].join('|');
            if (key === shownKey && s.state !== 'lobby' && s.state !== 'waiting') return;
            shownKey = key;
            body.replaceChildren();

            if (s.state === 'none') { setStatus('No game right now', 'hourglass'); body.append(el('p', 'No Quiz Clash is scheduled right now. Check back soon.', 'pt-6 text-center text-slate-500')); const results = el('a', 'See the latest results', 'btn btn-secondary mx-auto mb-6 mt-4 flex w-fit'); results.href = @js(route('leaderboards.show', 'quiz-clash')); body.append(results); return; }
            const twoLines = (first, second, cls) => { const p = el('div', undefined, 'py-4 text-center ' + cls); p.append(el('p', first, 'text-lg'), el('p', second, 'mt-1')); return p; };
            if (s.state === 'waiting') {
                setStatus(s.session.title, 'hourglass');
                const box = el('div', undefined, 'py-4 text-center text-slate-500');
                box.append(el('p', 'Lobby opens at ' + s.session.lobby_opens_label, 'text-lg'), el('p', 'Game starts at ' + s.session.starts_label, 'mt-1 text-lg'), el('p', 'Times are in IST', 'mt-1 text-[11px] opacity-80'));
                const zone = Intl.DateTimeFormat().resolvedOptions().timeZone;
                if (zone && ![@js(config('vgames.site_timezone')), 'Asia/Calcutta'].includes(zone)) {
                    const local = new Date(s.session.starts_at).toLocaleString(undefined, { weekday: 'short', hour: 'numeric', minute: '2-digit' });
                    box.append(el('p', 'Your time: ' + local, 'mt-1 text-sm'));
                }
                box.append(el('p', 'This page updates automatically', 'mt-3 text-sm'));
                body.append(box);
                updateMessageCard(performance.now());
                return;
            }
            if (s.state === 'lobby') {
                setStatus(s.session.title, 'door');
                body.append(s.joined ? twoLines('You are in Lobby', 'The game starts automatically', 'font-medium text-slate-700') : twoLines('Lobby open', 'Press “Join game” to take your seat', 'font-medium text-slate-700'));
                updateMessageCard(performance.now());
                if (s.session.music_url) {
                    const tip = el('div', undefined, 'pb-3 text-center text-slate-600');
                    const heading = withIcon('p', 'headphones', 20, 'flex items-center justify-center gap-2 font-semibold');
                    heading.firstChild.classList.add('text-indigo-600');
                    heading.append(el('span', 'Use Headphones'));
                    tip.append(heading, el('p', 'Do not disturb others', 'text-xs'));
                    paintMusicBtn(); body.append(tip, musicBtn);
                }
                return;
            }

            if (s.state === 'question') {
                if (!s.joined) {
                    setStatus('Game in progress', s.can_join ? 'bolt' : 'lock');
                    body.append(el('p', s.can_join ? 'Question ' + s.position + ' of ' + s.total + ' is running. Join now to play the rest.' : 'Joining is closed for this game.', 'py-4 text-center text-slate-600'));
                    return;
                }
                setStatus('Question ' + s.position + ' of ' + s.total, 'bolt');
                if (!s.question) return;
                body.append(el('p', s.question.question, 'text-lg font-bold leading-snug text-slate-900'));
                body.append(options(s.question, 'question'));
                const has = chosen !== undefined && chosen !== null;
                if (has) body.append(withIcon('p', 'lock', 16, 'flex items-center gap-2 font-medium text-indigo-700'));
                if (has) body.lastChild.append(el('span', 'Answer locked. Please wait...'));
                if (!has && leftQ[s.position]) { body.append(withIcon('p', 'lock', 16, 'flex items-center gap-2 rounded-xl bg-rose-50 px-3 py-2 text-sm font-semibold text-rose-700')); body.lastChild.append(el('span', LEFT_MESSAGE)); }
                if (timeUp) lockTimeUp();
                return;
            }

            if (s.state === 'results') {
                setStatus('Results ' + s.position + ' of ' + s.total, 'trophy');
                if (!s.revealed) { body.append(withIcon('p', 'hourglass', 18, 'flex items-center justify-center gap-2 py-8 font-semibold text-slate-500')); body.lastChild.append(el('span', 'Counting answers…')); return; }
                if (s.joined) {
                    const ok = s.my_answer && s.my_answer.points > 0;
                    const wasLeft = s.my_left || (!s.my_answer && leftQ[s.position]);
                    const chip = withIcon('p', ok ? 'check' : 'x', 18, 'flex items-center gap-2 rounded-2xl px-4 py-2.5 font-semibold ' + (ok ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'));
                    chip.append(el('span', ok ? 'Correct. +' + s.my_answer.points + ' points' : (s.my_answer ? 'Wrong answer — 0 points' : (wasLeft ? 'Left the game — 0 points' : 'No answer — 0 points'))));
                    body.append(chip);
                }
                if (s.question) body.append(el('p', s.question.question, 'text-lg font-bold leading-snug text-slate-900'));
                if (s.question) body.append(options(s.question, 'results'));
                if (s.reveal && s.reveal.explanation) body.append(el('p', s.reveal.explanation, 'rounded-xl bg-slate-50 px-3 py-2 text-sm text-slate-600'));
                if (s.final_next) {
                    const next = withIcon('p', 'trophy', 18, 'flex items-center justify-center gap-2 rounded-2xl bg-amber-50 px-4 py-2.5 font-semibold text-amber-700');
                    next.append(el('span', 'Final standings coming up'));
                    body.append(next);
                } else body.append(board(s.top, s.me));
                return;
            }

            if (s.state === 'finished') {
                setStatus('Leaderboard', 'trophy');
                if (s.hidden) body.append(el('p', 'The leaderboard for this game is not available.', 'py-6 text-center text-slate-500'));
                else if (s.revealed) body.append(finalBoard(s.top, s.me));
                else body.append(el('p', 'Counting final scores…', 'py-6 text-center text-slate-500'));
            }
        }

        async function send(position, choice) {
            if (picked[position] !== undefined || timeUp || leftQ[position]) return;
            picked[position] = choice;
            sfx('tap');
            shownKey = ''; render();
            let j = {}, ok = false;
            try {
                const r = await fetch(root.dataset.answerUrl, { method: 'POST', headers, body: JSON.stringify(Array.isArray(choice) ? { position, order: choice } : { position, choice }) });
                j = await r.json().catch(() => ({}));
                ok = r.ok;
            } catch (e) { j = { message: 'Network problem. Try again.' }; }
            if (ok) return;
            if (j.reason === 'duplicate') { load(); return; }
            if (j.reason === 'left') { delete picked[position]; leftQ[position] = true; msg.textContent = j.message || LEFT_MESSAGE; shownKey = ''; render(); return; }
            if (j.reason === 'late') { delete picked[position]; timeUp = true; msg.textContent = j.message || 'Too late.'; shownKey = ''; render(); return; }
            delete picked[position];
            msg.textContent = j.message || 'Could not send your answer.';
            shownKey = ''; render();
        }

        joinBtn.innerHTML = icon('door', 20) + '<span>Join game</span>';
        joinBtn.style.gap = '.5rem';
        joinBtn.onclick = async () => {
            joinBtn.disabled = true;
            const r = await fetch(root.dataset.joinUrl, { method: 'POST', headers });
            const j = await r.json().catch(() => ({}));
            joinBtn.disabled = false;
            if (r.ok && s && s.session && s.session.music_url && !audio && !musicMuted) startMusic();
            if (!r.ok) msg.textContent = j.message || 'Could not join.';
            shownKey = '';
            load();
        };

        clockIcon.innerHTML = icon('clock', 26);
        paintSoundBtn();
        const frame = () => { tick(); requestAnimationFrame(frame); };
        requestAnimationFrame(frame);
        setInterval(() => { if (document.hidden) tick(); }, 500);
        load();
    })();
    </script>
    @endauth
@endsection
