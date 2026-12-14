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

            <section id="qc" class="card space-y-4 px-5 py-5" aria-live="polite"
                data-state-url="{{ route('quiz-clash.state') }}"
                data-join-url="{{ route('quiz-clash.join') }}"
                data-answer-url="{{ route('quiz-clash.answer') }}"
                data-csrf="{{ csrf_token() }}">
                <p id="qc-status" class="text-slate-600">Loading&hellip;</p>
                <p id="qc-clock" class="text-3xl font-extrabold tabular-nums text-slate-900"></p>
                <div id="qc-body" class="space-y-3"></div>
                <button id="qc-join" type="button" class="btn btn-primary hidden">Join game</button>
                <p id="qc-msg" class="text-sm text-rose-600"></p>
            </section>
        @endguest
    </div>

    @auth
    <script>
    (() => {
        const root = document.getElementById('qc');
        if (!root) return;
        const $ = (id) => document.getElementById(id);
        const status = $('qc-status'), clock = $('qc-clock'), body = $('qc-body'), joinBtn = $('qc-join'), msg = $('qc-msg');
        let s = null, deadline = 0, timer = null, poll = null, answeredPos = 0, shownKey = '';

        const el = (tag, text, cls) => { const e = document.createElement(tag); if (text !== undefined) e.textContent = text; if (cls) e.className = cls; return e; };
        const fmt = (ms) => { const t = Math.max(0, Math.ceil(ms / 1000)); return Math.floor(t / 60) + ':' + String(t % 60).padStart(2, '0'); };
        const headers = { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': root.dataset.csrf };

        async function load() {
            clearTimeout(poll);
            try {
                const r = await fetch(root.dataset.stateUrl, { headers });
                if (r.status === 429) { poll = setTimeout(load, 8000); return; }
                s = await r.json();
            } catch (e) { poll = setTimeout(load, 8000); return; }
            deadline = performance.now() + (s.remaining_ms || 0);
            render();
            schedule();
        }

        function schedule() {
            if (s.state === 'none' || s.state === 'finished') { if (s.state === 'none') poll = setTimeout(load, 30000); return; }
            if ((s.state === 'results' || s.state === 'finished') && s.revealed === false) { poll = setTimeout(load, s.retry_ms || 1500); return; }
            if (s.state === 'waiting' || s.state === 'lobby') { poll = setTimeout(load, 5000); return; }
            // question or revealed results: refetch just after the phase ends (+ grace after a question window)
            const extra = s.state === 'question' ? 2500 : 300;
            poll = setTimeout(load, Math.max(500, deadline - performance.now() + extra));
        }

        function tick() {
            const left = deadline - performance.now();
            clock.textContent = ['waiting', 'lobby', 'question', 'results'].includes(s?.state) ? fmt(left) : '';
        }

        function board(rows, me) {
            const wrap = el('div', undefined, 'space-y-1');
            (rows || []).forEach(r => {
                const row = el('div', undefined, 'flex justify-between rounded-lg bg-slate-900/5 px-3 py-1.5 text-sm');
                row.append(el('span', r.rank + '. ' + r.name), el('span', String(r.score), 'font-semibold tabular-nums'));
                wrap.append(row);
            });
            if (me) wrap.append(el('p', 'Your rank: ' + me.rank + ' · ' + me.score + ' pts', 'pt-2 font-semibold text-slate-900'));
            return wrap;
        }

        function render() {
            msg.textContent = '';
            joinBtn.classList.toggle('hidden', !s.can_join);
            const key = [s.state, s.position, s.revealed, s.joined, s.answered].join('|');
            if (key === shownKey && s.state !== 'lobby' && s.state !== 'waiting') return;
            shownKey = key;
            body.replaceChildren();
            const count = s.players !== undefined ? s.players + '/' + s.max_players + ' players' : '';

            if (s.state === 'none') { status.textContent = 'No Quiz Clash is scheduled right now. Check back soon.'; return; }
            if (s.state === 'waiting') { status.textContent = s.session.title + ' — lobby opens in:'; return; }
            if (s.state === 'lobby') { status.textContent = (s.joined ? 'You are in. ' : '') + 'Game starts in: (' + count + ')'; return; }

            if (s.state === 'question') {
                if (!s.joined) {
                    status.textContent = s.can_join ? 'A game is in progress (question ' + s.position + ' of ' + s.total + ').' : 'Joining is closed for this game.';
                    return;
                }
                status.textContent = 'Question ' + s.position + ' of ' + s.total;
                if (!s.question) return;
                body.append(el('p', s.question.question, 'text-lg font-semibold text-slate-900'));
                const done = s.answered || answeredPos === s.position;
                s.question.options.forEach((opt, i) => {
                    const b = el('button', opt, 'btn btn-secondary w-full text-left');
                    b.type = 'button'; b.disabled = done;
                    b.onclick = () => send(s.position, i, b);
                    body.append(b);
                });
                if (done) body.append(el('p', 'Answer locked in. Wait for the results.', 'text-sm text-slate-500'));
                return;
            }

            if (s.state === 'results') {
                status.textContent = 'Results — question ' + s.position + ' of ' + s.total;
                if (!s.revealed) { body.append(el('p', 'Counting answers…', 'text-slate-500')); return; }
                if (s.reveal) {
                    body.append(el('p', 'Correct answer: option ' + (s.reveal.correct_index + 1), 'font-semibold text-emerald-700'));
                    if (s.reveal.explanation) body.append(el('p', s.reveal.explanation, 'text-sm text-slate-600'));
                }
                if (s.joined) body.append(el('p', s.my_answer ? ('You earned ' + s.my_answer.points + ' points.') : 'No answer — 0 points.', 'text-sm'));
                body.append(board(s.top, s.me));
                return;
            }

            if (s.state === 'finished') {
                status.textContent = 'Final leaderboard';
                if (s.revealed) body.append(board(s.top, s.me));
            }
        }

        async function send(position, choice, btn) {
            body.querySelectorAll('button').forEach(b => b.disabled = true);
            const r = await fetch(root.dataset.answerUrl, { method: 'POST', headers, body: JSON.stringify({ position, choice }) });
            const j = await r.json().catch(() => ({}));
            if (r.ok || j.reason === 'duplicate') { answeredPos = position; btn.classList.add('ring-2', 'ring-indigo-500'); body.append(el('p', 'Answer locked in. Wait for the results.', 'text-sm text-slate-500')); }
            else { msg.textContent = j.message || 'Could not send your answer.'; if (j.reason !== 'late') body.querySelectorAll('button').forEach(b => b.disabled = false); }
        }

        joinBtn.onclick = async () => {
            joinBtn.disabled = true;
            const r = await fetch(root.dataset.joinUrl, { method: 'POST', headers });
            const j = await r.json().catch(() => ({}));
            joinBtn.disabled = false;
            if (!r.ok) msg.textContent = j.message || 'Could not join.';
            shownKey = '';
            load();
        };

        timer = setInterval(() => s && tick(), 250);
        load();
    })();
    </script>
    @endauth
@endsection
