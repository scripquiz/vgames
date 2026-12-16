@extends('layouts.app', ['title' => 'Quiz Clash'])

@section('content')
    <div class="mx-auto max-w-2xl space-y-6">
        <header>
            <a href="{{ route('home') }}" class="eyebrow transition hover:text-indigo-800">&larr; Home</a>
            <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-2">
                <h1 class="text-3xl font-extrabold text-slate-900 sm:text-4xl">Quiz Clash</h1>
                <button type="button" popovertarget="how-to-play" class="how-to-play-badge">How to Play</button>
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
                data-csrf="{{ csrf_token() }}">
                <div class="flex items-center justify-between gap-3 bg-gradient-to-r from-indigo-600 to-violet-600 px-5 py-3 text-white">
                    <p class="flex min-w-0 items-center gap-2 text-sm font-semibold">
                        <span id="qc-status-icon" class="shrink-0"></span>
                        <span id="qc-status" class="truncate">Loading&hellip;</span>
                    </p>
                    <p id="qc-players" class="hidden shrink-0 items-center gap-1.5 rounded-full bg-white/20 px-3 py-1 text-sm font-bold tabular-nums"></p>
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
            body = $('qc-body'), joinBtn = $('qc-join'), msg = $('qc-msg');
        let s = null, clockOffset = 0, bestRtt = Infinity, lastText = '', lastSecs = Infinity, phaseKey = '', deadline = 0, poll = null, shownKey = '', timeUp = false;
        const picked = {};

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
        };
        const icon = (n, size, extra) => svg(ICONS[n], size, extra);

        const el = (tag, text, cls) => { const e = document.createElement(tag); if (text !== undefined) e.textContent = text; if (cls) e.className = cls; return e; };
        const withIcon = (tag, name, size, cls) => { const e = el(tag, undefined, cls); const i = el('span'); i.innerHTML = icon(name, size); i.className = 'shrink-0'; e.append(i); return e; };
        const fmt = (ms) => { const t = Math.max(0, Math.ceil(ms / 1000)); return t >= 60 ? Math.floor(t / 60) + ':' + String(t % 60).padStart(2, '0') : String(t); };
        const headers = { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': root.dataset.csrf };
        const LETTERS = ['A', 'B', 'C', 'D', 'E', 'F'];

        const FADE_IN_MS = 2500, FADE_OUT_MS = 5000;
        let audio = null, audioUrl = '', audioStartedAt = 0, musicMuted = localStorage.getItem('qc-music-muted') === '1';
        const musicBtn = el('button', undefined, 'btn btn-secondary w-full');
        musicBtn.type = 'button';
        musicBtn.style.animation = 'none';

        function paintMusicBtn() {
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
            const fadeOut = Math.max(0, Math.min(1, remaining / FADE_OUT_MS));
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
                musicMuted = !musicMuted;
                localStorage.setItem('qc-music-muted', musicMuted ? '1' : '0');
                audio.muted = musicMuted;
                paintMusicBtn();
            } else {
                musicMuted = false;
                localStorage.setItem('qc-music-muted', '0');
                startMusic();
            }
        };

        let endAudio = null, endPlayed = false;
        function playEndMusic() {
            const url = s && s.state === 'finished' && s.session ? s.session.end_music_url : null;
            if (!url || endPlayed) return;
            endPlayed = true;
            endAudio = new Audio(url);
            endAudio.muted = musicMuted;
            endAudio.play().catch(() => {});
        }

        function musicTick(now) {
            if (!audio || audio.paused) return;
            if (!s || s.state !== 'lobby') { stopMusic(); return; }
            audio.volume = musicVolume();
        }

        async function load() {
            clearTimeout(poll);
            try {
                const sentAt = Date.now();
                const r = await fetch(root.dataset.stateUrl, { headers });
                if (r.status === 429) { poll = setTimeout(load, 5000); return; }
                s = await r.json();
                const receivedAt = Date.now();
                const rtt = receivedAt - sentAt;
                if (s.server_ms && rtt <= bestRtt) { bestRtt = rtt; clockOffset = s.server_ms - (sentAt + receivedAt) / 2; }
            } catch (e) { poll = setTimeout(load, 5000); return; }
            const nextDeadline = performance.now() + (s.ends_at_ms ? s.ends_at_ms - (Date.now() + clockOffset) : (s.remaining_ms || 0));
            const nextKey = s.state + ':' + s.position;
            if (nextKey !== phaseKey || Math.abs(nextDeadline - deadline) > 250) {
                phaseKey = nextKey;
                deadline = nextDeadline;
                lastSecs = Infinity;
            }
            if (s.state !== 'lobby') stopMusic();
            playEndMusic();
            timeUp = s.state === 'question' && (s.remaining_ms || 0) <= 0;
            if (s.state === 'question') { if (s.my_choice !== undefined && s.my_choice !== null) picked[s.position] = s.my_choice; }
            if (s.state === 'results' && s.my_answer) picked[s.position] = s.my_answer.choice;
            render();
            schedule();
        }

        function schedule() {
            if (s.state === 'none') { poll = setTimeout(load, 30000); return; }
            if (s.state === 'finished' && s.revealed !== false) return;
            if ((s.state === 'results' || s.state === 'finished') && s.revealed === false) { poll = setTimeout(load, s.retry_ms || 1000); return; }
            if (s.state === 'waiting' || s.state === 'lobby') { poll = setTimeout(load, Math.min(5000, Math.max(500, deadline - performance.now() + 300))); return; }
            poll = setTimeout(load, Math.max(300, deadline - performance.now() + 250));
        }

        function resultsEnd() { return deadline - (s.grace_ms || 0); }

        function tick() {
            if (!s) return;
            const now = performance.now();
            musicTick(now);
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
            lastSecs = Math.min(lastSecs, Math.max(0, Math.ceil(left / 1000)));
            const text = fmt(lastSecs * 1000);
            if (text !== lastText) { lastText = text; clock.textContent = text; }
            if (total > 0) { bar.parentElement.classList.remove('hidden'); bar.style.width = Math.max(0, Math.min(100, left / total * 100)) + '%'; bar.classList.toggle('from-rose-500', left < 10000 && s.state === 'question'); bar.classList.toggle('to-orange-500', left < 10000 && s.state === 'question'); }
            else bar.parentElement.classList.add('hidden');
        }

        function lockTimeUp() {
            body.querySelectorAll('button.qc-opt').forEach(b => b.disabled = true);
            if (!picked[s.position] && picked[s.position] !== 0) {
                status.textContent = "Time's up";
                if (!body.querySelector('[data-timeup]')) { const n = withIcon('p', 'hourglass', 18, 'flex items-center gap-2 text-sm font-semibold text-amber-600'); n.dataset.timeup = '1'; n.append(el('span', "Time's up — counting answers…")); body.append(n); }
            }
        }

        function setStatus(text, ic) { status.textContent = text; statusIcon.innerHTML = icon(ic || 'sparkle', 18); }

        function medal(rank) {
            const c = ['bg-amber-400 text-amber-950', 'bg-slate-300 text-slate-800', 'bg-orange-300 text-orange-950'][rank - 1] || 'bg-slate-100 text-slate-600';
            const m = el('span', undefined, 'flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-sm font-extrabold ' + c);
            if (rank === 1) m.innerHTML = icon('crown', 16); else m.textContent = String(rank);
            return m;
        }

        function board(rows, me, title) {
            const wrap = el('div', undefined, 'space-y-2');
            wrap.append(withIcon('h3', 'trophy', 18, 'flex items-center gap-2 text-sm font-extrabold uppercase tracking-wide text-slate-500'));
            wrap.firstChild.append(el('span', title || 'Leaderboard'));
            (rows || []).forEach(r => {
                const mine = me && r.rank === me.rank;
                const row = el('div', undefined, 'flex items-center gap-3 rounded-xl border px-3 py-2 ' + (mine ? 'border-indigo-400 bg-indigo-50 ring-1 ring-indigo-300' : 'border-slate-100 bg-slate-50'));
                row.append(medal(r.rank), el('span', r.name + (mine ? ' (you)' : ''), 'min-w-0 flex-1 truncate text-base font-semibold text-slate-800'), el('span', String(r.score), 'font-display text-xl font-extrabold tabular-nums text-slate-900'));
                wrap.append(row);
            });
            if (me && !(rows || []).some(r => r.rank === me.rank)) {
                const row = el('div', undefined, 'flex items-center gap-3 rounded-xl border border-indigo-400 bg-indigo-50 px-3 py-2 ring-1 ring-indigo-300');
                row.append(medal(me.rank > 3 ? me.rank : 4), el('span', 'You', 'flex-1 text-base font-semibold text-slate-800'), el('span', String(me.score), 'font-display text-xl font-extrabold tabular-nums text-slate-900'));
                wrap.append(row);
            }
            return wrap;
        }

        function options(q, mode) {
            const wrap = el('div', undefined, 'grid gap-2.5');
            const chosen = picked[s.position];
            const hasChoice = chosen !== undefined && chosen !== null;
            q.options.forEach((opt, i) => {
                const isChosen = hasChoice && chosen === i;
                const isCorrect = mode === 'results' && s.reveal && s.reveal.correct_index === i;
                const isWrong = mode === 'results' && isChosen && !isCorrect;
                let cls = 'border-slate-200 bg-white text-slate-800 hover:border-indigo-400 hover:bg-indigo-50';
                let badge = 'bg-slate-100 text-slate-600';
                if (mode === 'results') { cls = 'border-slate-200 bg-white text-slate-500 opacity-70'; }
                if (isChosen && mode === 'question') { cls = 'border-indigo-600 bg-indigo-50 text-indigo-950 ring-2 ring-indigo-500 shadow-md'; badge = 'bg-indigo-600 text-white'; }
                if (isCorrect) { cls = 'border-emerald-500 bg-emerald-50 text-emerald-950 ring-2 ring-emerald-400 opacity-100'; badge = 'bg-emerald-500 text-white'; }
                if (isWrong) { cls = 'border-rose-500 bg-rose-50 text-rose-950 ring-2 ring-rose-300 opacity-100'; badge = 'bg-rose-500 text-white'; }
                const b = el('button', undefined, 'qc-opt flex w-full items-center gap-3 rounded-2xl border-2 px-3 py-3 text-left font-semibold disabled:cursor-default ' + cls);
                b.type = 'button';
                b.disabled = mode === 'results' || hasChoice || timeUp;
                if (isChosen && mode === 'question') b.setAttribute('aria-pressed', 'true');
                b.append(el('span', LETTERS[i] || String(i + 1), 'flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-sm font-extrabold ' + badge), el('span', opt, 'min-w-0 flex-1'));
                if (isCorrect || isWrong || (isChosen && mode === 'question')) { const t = el('span'); t.className = 'shrink-0'; t.innerHTML = icon(isWrong ? 'x' : 'check', 22); b.append(t); }
                if (mode === 'question') b.onclick = () => send(s.position, i);
                wrap.append(b);
            });
            return wrap;
        }

        function render() {
            msg.textContent = '';
            joinBtn.style.display = s.can_join ? '' : 'none';
            if (s.players !== undefined && s.state !== 'none') {
                playersEl.innerHTML = icon('users', 16);
                playersEl.append(document.createTextNode(String(s.players)));
                playersEl.title = s.players + (s.players === 1 ? ' player joined' : ' players joined');
                playersEl.classList.remove('hidden'); playersEl.classList.add('flex');
            } else { playersEl.classList.add('hidden'); playersEl.classList.remove('flex'); }

            const chosen = picked[s.position];
            const key = [s.state, s.position, s.revealed, s.joined, chosen, timeUp].join('|');
            if (key === shownKey && s.state !== 'lobby' && s.state !== 'waiting') return;
            shownKey = key;
            body.replaceChildren();

            if (s.state === 'none') { setStatus('No game right now', 'hourglass'); body.append(el('p', 'No Quiz Clash is scheduled right now. Check back soon.', 'py-6 text-center text-slate-500')); return; }
            const twoLines = (first, second, cls) => { const p = el('div', undefined, 'py-4 text-center ' + cls); p.append(el('p', first, 'text-lg'), el('p', second, 'mt-1')); return p; };
            if (s.state === 'waiting') { setStatus(s.session.title, 'hourglass'); body.append(twoLines('Lobby opens 5 minutes early', 'Please stay here', 'text-slate-500')); return; }
            if (s.state === 'lobby') {
                setStatus(s.session.title, 'door');
                body.append(s.joined ? twoLines('You are in Lobby', 'The game starts automatically', 'font-medium text-slate-700') : twoLines('Lobby open', 'Press “Join game” to take your seat', 'font-medium text-slate-700'));
                if (s.session.music_url) {
                    const tip = el('div', undefined, 'pb-3 text-center text-slate-600');
                    const tipIcon = el('div', undefined, 'mb-1 flex justify-center text-indigo-600');
                    tipIcon.innerHTML = icon('headphones', 28);
                    tip.append(tipIcon, el('p', 'Use Headphones', 'font-semibold'), el('p', 'Do not disturb others', 'text-sm'));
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
                body.append(el('p', s.question.question, 'text-xl font-extrabold leading-snug text-slate-900'));
                body.append(options(s.question, 'question'));
                const has = chosen !== undefined && chosen !== null;
                if (has) body.append(withIcon('p', 'lock', 16, 'flex items-center gap-2 text-sm font-medium text-indigo-700'));
                if (has) body.lastChild.append(el('span', 'Answer locked. Please wait...'));
                if (timeUp) lockTimeUp();
                return;
            }

            if (s.state === 'results') {
                setStatus('Results ' + s.position + ' of ' + s.total, 'trophy');
                if (!s.revealed) { body.append(withIcon('p', 'hourglass', 18, 'flex items-center justify-center gap-2 py-8 font-semibold text-slate-500')); body.lastChild.append(el('span', 'Counting answers…')); return; }
                if (s.question) body.append(el('p', s.question.question, 'text-base font-bold text-slate-900'));
                if (s.question) body.append(options(s.question, 'results'));
                if (s.reveal && s.reveal.explanation) body.append(el('p', s.reveal.explanation, 'rounded-xl bg-slate-50 px-3 py-2 text-sm text-slate-600'));
                if (s.joined) {
                    const ok = s.my_answer && s.my_answer.points > 0;
                    const chip = withIcon('p', ok ? 'check' : 'x', 18, 'flex items-center gap-2 rounded-xl px-3 py-2 text-sm font-bold ' + (ok ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'));
                    chip.append(el('span', ok ? 'Correct! +' + s.my_answer.points + ' points' : (s.my_answer ? 'Wrong answer — 0 points' : 'No answer — 0 points')));
                    body.append(chip);
                }
                body.append(board(s.top, s.me));
                return;
            }

            if (s.state === 'finished') {
                setStatus('Leaderboard', 'trophy');
                if (s.revealed) body.append(board(s.top, s.me, 'Final standings'));
                else body.append(el('p', 'Counting final scores…', 'py-6 text-center text-slate-500'));
            }
        }

        async function send(position, choice) {
            if (picked[position] !== undefined || timeUp) return;
            picked[position] = choice;
            shownKey = ''; render();
            let j = {}, ok = false;
            try {
                const r = await fetch(root.dataset.answerUrl, { method: 'POST', headers, body: JSON.stringify({ position, choice }) });
                j = await r.json().catch(() => ({}));
                ok = r.ok;
            } catch (e) { j = { message: 'Network problem. Try again.' }; }
            if (ok) return;
            if (j.reason === 'duplicate') { load(); return; }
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
        const frame = () => { tick(); requestAnimationFrame(frame); };
        requestAnimationFrame(frame);
        setInterval(() => { if (document.hidden) tick(); }, 500);
        load();
    })();
    </script>
    @endauth
@endsection
