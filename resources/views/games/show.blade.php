@extends('layouts.app', ['title' => $game->name])

@section('content')
    @use('App\Support\Format')

    @php($hasHowToPlay = view()->exists('games.how-to-play.'.$game->slug))

    <div class="mx-auto max-w-3xl space-y-6">
        <header>
            <a href="{{ route('home') }}" class="eyebrow transition hover:text-indigo-800">&larr; Home</a>
            <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-2">
                <h1 class="text-3xl font-extrabold text-slate-900 sm:text-4xl">{{ $game->name }}</h1>
                @if ($hasHowToPlay)
                    <button type="button" popovertarget="how-to-play" class="how-to-play-badge">
                        <svg viewBox="0 0 20 20" fill="currentColor" class="size-4" aria-hidden="true">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm1-11.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0ZM9 9a1 1 0 0 1 2 0v5a1 1 0 1 1-2 0V9Z" clip-rule="evenodd" />
                        </svg>
                        How to Play
                    </button>
                @endif
            </div>
        </header>

        @if ($hasHowToPlay)
            <div id="how-to-play" popover class="mode-help">
                <h2 class="text-lg font-extrabold text-slate-900">How to play {{ $game->name }}</h2>
                @include('games.how-to-play.'.$game->slug)
                <button type="button" popovertarget="how-to-play" popovertargetaction="hide" class="btn btn-primary w-full">Got it</button>
            </div>
        @endif

        {{-- With no round, nothing scheduled and no practice, the blocked card below already says so. --}}
        @unless (! $round && ! $next && $practiceBlocked)
        <section class="card flex flex-wrap items-center justify-between gap-3 px-5 py-4 text-sm text-slate-600">
            @if ($round)
                <p class="flex items-center gap-2" data-countdown-done="This round has ended.">
                    <span class="size-2 animate-pulse rounded-full bg-emerald-500" aria-hidden="true"></span>
                    Round ends in
                    <span class="font-mono font-semibold tabular-nums text-slate-900" data-countdown="{{ $round->ends_at->toIso8601String() }}">{{ Format::local($round->ends_at) }}</span>
                </p>
                @if ($canPlayLive)
                    <p data-attempts-left class="rounded-full bg-slate-900/5 px-3 py-1">
                        <span class="font-semibold text-slate-900">{{ $attemptsLeft }}</span>
                        {{ Str::plural('attempt', $attemptsLeft) }} left
                    </p>
                @endif
            @elseif ($next?->showsCountdown())
                <p data-countdown-done="The round is now live. Reload to play.">
                    The next round starts in
                    <span class="font-mono font-semibold tabular-nums text-slate-900" data-countdown="{{ $next->starts_at->toIso8601String() }}">{{ Format::local($next->starts_at) }}</span>.
                </p>
            @elseif ($next)
                <p>
                    The next round is on
                    <span class="font-semibold text-slate-900">{{ Format::local($next->starts_at) }}</span>.
                </p>
            @else
                <p>No round is scheduled right now.{{ $practiceOpen ? ' You can still practise.' : '' }}</p>
            @endif
        </section>
        @endunless

        {{-- Every logged-out visitor. --}}
        @guest
            @unless ($practiceBlocked)
            <div class="notice border-indigo-200 bg-indigo-50/80 text-indigo-900">
                <a href="{{ route('register') }}" class="font-semibold underline underline-offset-4">Sign up</a>
                to compete against other players
            </div>
            @endunless
        @endguest

        @if ($unverified)
            <div class="notice border-amber-200 bg-amber-50/80 text-amber-900">
                Verify your email address to compete.{{ $practiceOpen ? ' Until then you can practise.' : '' }}
                <a href="{{ route('verification.notice') }}" class="font-semibold underline underline-offset-4">Resend the link</a>
            </div>
        @elseif ($pendingApproval)
            <div class="notice border-amber-200 bg-amber-50/80 text-amber-900">
                Your account is waiting for approval.{{ $practiceOpen ? ' You can practise until it is approved.' : '' }}
            </div>
        @elseif ($round && $attemptsLeft === 0 && ! $practiceBlocked)
            <div class="notice border-slate-200 bg-white/70 text-slate-700">
                @if ($practiceOpen)
                    You've used all your attempts for this round.
                @else
                    You have already participated. The leaderboard will be available after the round ends.
                @endif
            </div>
        @endif

        @if ($mode === 'ranked' && $game->attempts_per_round === 1)
            <div data-live-only class="notice border-amber-200 bg-amber-50/80 text-amber-900">
                You get one attempt. It is used as soon as you press Start, so don't refresh or leave the page.
            </div>
        @endif

        {{-- Only players who can play Live have a choice. app.js removes it when a Live attempt starts. --}}
        @if ($canPlayLive && $practiceOpen)
            <nav data-mode-tabs aria-label="Play mode" class="grid grid-cols-2 gap-1 rounded-full bg-slate-900/5 p-1 text-center text-sm font-semibold">
                @foreach (['ranked' => 'Live', 'practice' => 'Practice'] as $tab => $label)
                    <a
                        href="{{ route('games.show', $tab === 'practice' ? ['game' => $game, 'mode' => 'practice'] : ['game' => $game]) }}"
                        @if ($mode === $tab) aria-current="page" @endif
                        @class(['rounded-full px-4 py-2.5 transition', 'bg-white text-slate-900 shadow-sm' => $mode === $tab, 'text-slate-600 hover:text-slate-900' => $mode !== $tab])
                    >{{ $label }}</a>
                @endforeach
            </nav>
        @endif

        @if ($practiceBlocked)
            <div class="card space-y-3 p-6 text-sm text-slate-700" data-practice-blocked>
                @if (! $round)
                    <p>This game is not available right now.{{ $next ? ' Come back when the next round starts.' : '' }}</p>
                    @if ($otherPracticeGames)
                        <p><a href="{{ route('home') }}" class="font-semibold underline underline-offset-4">Play other games.</a></p>
                    @endif
                @else
                @guest
                    <p>
                        <a href="{{ route('register') }}" class="font-semibold underline underline-offset-4">Register</a>
                        to participate in Live games. If you are a registered user,
                        <a href="{{ route('login') }}" class="font-semibold underline underline-offset-4">log in</a>
                        to participate.
                    </p>
                    @if ($otherPracticeGames)
                        <p>Don't want to register? <a href="{{ route('home') }}" class="font-semibold underline underline-offset-4">Play other Practice games.</a></p>
                    @endif
                @else
                    @if ($unverified || $pendingApproval)
                        <p>{{ $unverified ? 'Verify your email address to compete in Live games.' : 'Your account is waiting for approval before you can compete in Live games.' }}</p>
                    @elseif ($attemptsLeft === 0)
                        <p>You have already participated. The leaderboard will be available after the round ends.</p>
                    @else
                        <p>Practice is not available for this game.</p>
                    @endif
                    @if ($otherPracticeGames)
                        <p><a href="{{ route('home') }}" class="font-semibold underline underline-offset-4">Play other Practice games.</a></p>
                    @endif
                @endguest
                @endif
            </div>
        @else
        <div data-game-frame>
            {{-- Both states are rendered; app.js switches data-mode if a Live attempt falls back to practice. --}}
            <div data-mode-banner data-mode="{{ $mode }}" class="mode-banner">
                <button type="button" popovertarget="mode-help" title="What are Live mode and Practice mode?">
                    <span class="when-live">Live mode</span>
                    <span class="when-practice">Practice mode</span>
                    <svg class="mode-info" viewBox="0 0 20 20" fill="currentColor" role="img" aria-label="About Live and Practice mode">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm1-11.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0ZM9 9a1 1 0 0 1 2 0v5a1 1 0 1 1-2 0V9Z" clip-rule="evenodd" />
                    </svg>
                </button>
                <div id="mode-help" popover class="mode-help">
                    <p>
                        <strong class="text-green-700">Live mode:</strong>
                        your score counts on the leaderboard. You need a verified email address and an approved account.
                        This game gives {{ $game->attempts_per_round }} {{ Str::plural('attempt', $game->attempts_per_round) }} per round,
                        and the leaderboard is shown after the round ends.
                    </p>
                    @if ($practiceOpen)
                    <p>
                        <strong class="text-blue-700">Practice mode:</strong>
                        just for fun. It is available whenever this game offers it, uses a different puzzle from the Live one, and scores are not saved.
                    </p>
                    @endif
                    <button type="button" popovertarget="mode-help" popovertargetaction="hide" class="btn btn-primary w-full">Close</button>
                </div>
            </div>

            <div
                data-game-mount
                data-slug="{{ $game->slug }}"
                data-mode="{{ $mode }}"
                data-practice="{{ $practiceOpen ? '1' : '0' }}"
                data-seed="{{ $practiceSeed }}"
                data-config='@json($game->config ?? [])'
                data-start-url="{{ route('play.start') }}"
                data-submit-url="{{ route('play.submit') }}"
                data-questions-url="{{ route('play.questions') }}"
                class="card flex min-h-80 items-center justify-center p-4 text-sm text-slate-500 sm:p-6"
            >
                <noscript>This game needs JavaScript.</noscript>
                Loading game…
            </div>
        </div>
        @endif

        <p class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-slate-400">
            <a href="{{ route('leaderboards.show', $game) }}" class="link">
                {{ $leaderboardRound ? 'See the latest leaderboard' : 'Leaderboard' }}
            </a>
            ·
            <a href="{{ route('pages.rules') }}" class="link">Rules</a>
        </p>
    </div>
@endsection
