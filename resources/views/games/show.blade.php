@extends('layouts.app', ['title' => $game->name])

@section('content')
    @use('App\Support\Format')

    <div class="mx-auto max-w-3xl space-y-6">
        <header>
            <a href="{{ route('home') }}" class="eyebrow transition hover:text-indigo-800">&larr; All games</a>
            <h1 class="mt-3 text-3xl font-extrabold text-slate-900 sm:text-4xl">{{ $game->name }}</h1>
            @if ($game->description)
                <p class="mt-2 leading-relaxed text-slate-600">{{ $game->description }}</p>
            @endif
        </header>

        <section class="card flex flex-wrap items-center justify-between gap-3 px-5 py-4 text-sm text-slate-600">
            @if ($round)
                <p class="flex items-center gap-2">
                    <span class="size-2 animate-pulse rounded-full bg-emerald-500" aria-hidden="true"></span>
                    Round ends in
                    <span class="font-mono font-semibold tabular-nums text-slate-900" data-countdown="{{ $round->ends_at->toIso8601String() }}">{{ Format::local($round->ends_at) }}</span>
                </p>
                @if ($mode !== 'practice')
                    <p data-attempts-left class="rounded-full bg-slate-900/5 px-3 py-1">
                        <span class="font-semibold text-slate-900">{{ $attemptsLeft }}</span>
                        {{ Str::plural('attempt', $attemptsLeft) }} left
                    </p>
                @endif
            @elseif ($next)
                <p>
                    The next round starts in
                    <span class="font-mono font-semibold tabular-nums text-slate-900" data-countdown="{{ $next->starts_at->toIso8601String() }}">{{ Format::local($next->starts_at) }}</span>.
                    You can practise until then.
                </p>
            @else
                <p>No round is scheduled right now. You can still practise.</p>
            @endif
        </section>

        @if ($mode === 'guest')
            <div class="notice border-indigo-200 bg-indigo-50/80 text-indigo-900">
                You're playing as a guest, so your score won't appear on the leaderboard.
                <a href="{{ route('register') }}" class="font-semibold underline underline-offset-4">Register to compete</a>
                or <a href="{{ route('login') }}" class="font-semibold underline underline-offset-4">log in</a>.
            </div>
        @elseif ($unverified)
            <div class="notice border-amber-200 bg-amber-50/80 text-amber-900">
                Verify your email address to compete. Until then you can practise.
                <a href="{{ route('verification.notice') }}" class="font-semibold underline underline-offset-4">Resend the link</a>
            </div>
        @elseif ($pendingApproval)
            <div class="notice border-amber-200 bg-amber-50/80 text-amber-900">
                Your account is waiting for approval. You can practise until it is approved.
            </div>
        @elseif ($round && $attemptsLeft === 0)
            <div class="notice border-slate-200 bg-white/70 text-slate-700">
                You've used all your attempts for this round. Practice mode doesn't count towards the leaderboard.
            </div>
        @endif

        <div class="flex items-center gap-2 text-xs font-medium uppercase tracking-wider text-slate-500">
            Mode:
            <span @class([
                'rounded-full px-2.5 py-0.5 ring-1',
                'bg-indigo-50 text-indigo-700 ring-indigo-200' => $mode === 'ranked',
                'bg-sky-50 text-sky-700 ring-sky-200' => $mode === 'guest',
                'bg-slate-100 text-slate-700 ring-slate-200' => $mode === 'practice',
            ])>{{ $mode }}</span>
        </div>

        <div
            data-game-mount
            data-slug="{{ $game->slug }}"
            data-mode="{{ $mode }}"
            data-seed="{{ $mode === 'practice' ? $practiceSeed : $round?->seed }}"
            data-config='@json($game->config ?? [])'
            data-start-url="{{ route('play.start') }}"
            data-submit-url="{{ route('play.submit') }}"
            class="card flex min-h-80 items-center justify-center p-4 text-sm text-slate-500 sm:p-6"
        >
            <noscript>This game needs JavaScript.</noscript>
            Loading game…
        </div>

        <p class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-slate-400">
            <a href="{{ route('leaderboards.show', $game) }}" class="link">
                {{ $leaderboardRound ? 'See the latest leaderboard' : 'Leaderboard' }}
            </a>
            ·
            <a href="{{ route('pages.rules') }}" class="link">Rules</a>
        </p>
    </div>
@endsection
