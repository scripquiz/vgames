@extends('layouts.app', ['title' => $game->name])

@section('content')
    @use('App\Support\Format')

    <div class="mx-auto max-w-3xl space-y-6">
        <header>
            <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">{{ $game->name }}</h1>
            @if ($game->description)
                <p class="mt-2 text-slate-600">{{ $game->description }}</p>
            @endif
        </header>

        <section class="rounded-lg border border-slate-200 bg-white p-4 text-sm shadow-sm sm:p-5">
            @if ($round)
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p>
                        Round ends in
                        <span class="font-mono font-medium" data-countdown="{{ $round->ends_at->toIso8601String() }}">{{ Format::local($round->ends_at) }}</span>
                    </p>
                    @if ($mode !== 'practice')
                        <p data-attempts-left>
                            <span class="font-semibold">{{ $attemptsLeft }}</span>
                            {{ Str::plural('attempt', $attemptsLeft) }} left
                        </p>
                    @endif
                </div>
            @elseif ($next)
                <p>
                    The next round starts in
                    <span class="font-mono font-medium" data-countdown="{{ $next->starts_at->toIso8601String() }}">{{ Format::local($next->starts_at) }}</span>.
                    You can practise until then.
                </p>
            @else
                <p>No round is scheduled right now. You can still practise.</p>
            @endif
        </section>

        @if ($mode === 'guest')
            <div class="rounded-lg border border-indigo-200 bg-indigo-50 p-4 text-sm text-indigo-900">
                You're playing as a guest, so your score won't appear on the leaderboard.
                <a href="{{ route('register') }}" class="font-medium underline">Register to compete</a>
                or <a href="{{ route('login') }}" class="font-medium underline">log in</a>.
            </div>
        @elseif ($unverified)
            <div class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                Verify your email address to compete. Until then you can practise.
                <a href="{{ route('verification.notice') }}" class="font-medium underline">Resend the link</a>
            </div>
        @elseif ($pendingApproval)
            <div class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                Your account is waiting for approval. You can practise until it is approved.
            </div>
        @elseif ($round && $attemptsLeft === 0)
            <div class="rounded-lg border border-slate-200 bg-slate-50 p-4 text-sm text-slate-700">
                You've used all your attempts for this round. Practice mode doesn't count towards the leaderboard.
            </div>
        @endif

        <div class="flex items-center gap-2 text-xs font-medium uppercase tracking-wide text-slate-500">
            Mode:
            <span @class([
                'rounded px-2 py-0.5',
                'bg-indigo-100 text-indigo-800' => $mode === 'ranked',
                'bg-sky-100 text-sky-800' => $mode === 'guest',
                'bg-slate-200 text-slate-700' => $mode === 'practice',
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
            class="flex min-h-80 items-center justify-center rounded-lg border border-slate-200 bg-white p-4 text-sm text-slate-500 shadow-sm"
        >
            <noscript>This game needs JavaScript.</noscript>
            Loading game…
        </div>

        <p class="text-sm">
            <a href="{{ route('leaderboards.show', $game) }}" class="text-indigo-700 hover:underline">
                {{ $leaderboardRound ? 'See the latest leaderboard' : 'Leaderboard' }}
            </a>
            ·
            <a href="{{ route('pages.rules') }}" class="text-indigo-700 hover:underline">Rules</a>
        </p>
    </div>
@endsection
