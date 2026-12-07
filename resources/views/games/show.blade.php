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
                @if ($mode === 'ranked')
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

        {{-- Every logged-out visitor. app.js repeats it when a game ends. --}}
        @guest
            <div data-signup class="notice border-indigo-200 bg-indigo-50/80 text-indigo-900">
                <a href="{{ route('register') }}" class="font-semibold underline underline-offset-4">Sign up</a>
                to compete against other players and appear on the leaderboard.
                Already registered? <a href="{{ route('login') }}" class="font-semibold underline underline-offset-4">Log in</a>.
            </div>
        @endguest

        @if ($unverified)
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

        {{-- Both states are rendered; app.js switches data-mode if a Live attempt falls back to practice. --}}
        <div data-mode-banner data-mode="{{ $mode }}" class="mode-banner">
            <p class="when-live">
                <span class="mode-name"><span class="size-2.5 animate-pulse rounded-full bg-white" aria-hidden="true"></span> Live</span>
                <span>Your score counts on the leaderboard.</span>
            </p>
            <p class="when-practice">
                <span class="mode-name">Practice</span>
                <span>Just for fun: not scored, and a different puzzle from the Live one.</span>
            </p>
        </div>

        @if ($mode === 'ranked' && $game->attempts_per_round === 1)
            <div data-live-only class="notice border-amber-200 bg-amber-50/80 text-amber-900">
                You get one attempt. It is used as soon as you press Start, so don't refresh or leave the page.
            </div>
        @endif

        <div
            data-game-mount
            data-slug="{{ $game->slug }}"
            data-mode="{{ $mode }}"
            data-seed="{{ $practiceSeed }}"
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
