@extends('layouts.app')

@section('content')
    @use('App\Support\Format')

    <section class="relative py-10 text-center sm:py-16">
        <p class="eyebrow">Live game rounds</p>
        <h1 class="mt-4 text-4xl font-extrabold text-slate-900 sm:text-6xl">
            Viviliam <span class="bg-gradient-to-r from-indigo-600 via-violet-600 to-pink-500 bg-clip-text text-transparent">Games</span>
        </h1>
        <p class="mx-auto mt-5 max-w-xl text-base leading-relaxed text-slate-600 sm:text-lg">
            Join the scheduled Live rounds, practise games and climb the leaderboard.
        </p>

        <div class="mt-8 flex flex-wrap justify-center gap-3">
            @auth
                <a href="{{ route('profile') }}" class="btn btn-primary">Go to your profile</a>
            @else
                <a href="{{ route('register') }}" class="btn btn-primary">Create an account</a>
                <a href="{{ route('login') }}" class="btn btn-secondary">Log in</a>
            @endauth
        </div>
    </section>

    <section aria-labelledby="today-heading" class="mb-8">
        <h2 id="today-heading" class="text-2xl font-bold text-slate-900">Today's games</h2>
        @if ($today->isEmpty())
            <p class="mt-3 rounded-2xl border border-dashed border-slate-300 bg-white/60 p-6 text-center text-sm text-slate-500">No game today</p>
        @else
            <ul class="mt-3 divide-y divide-slate-200 overflow-hidden rounded-2xl border border-slate-200 bg-white">
                @foreach ($today as $event)
                    @php $isLiveNow = $event['startsAt'] <= now(); @endphp
                    <li @class([
                        'relative flex items-center justify-between gap-3 px-4 py-3 text-sm',
                        'border-l-4 border-l-emerald-500 bg-emerald-50/60 transition hover:bg-emerald-100/70' => $isLiveNow,
                    ])>
                        <div>
                            <div class="flex items-center gap-2">
                                <a href="{{ $event['url'] }}" @class([
                                    'font-semibold text-slate-900',
                                    'after:absolute after:inset-0 focus-visible:outline-none focus-visible:after:ring-2 focus-visible:after:ring-inset focus-visible:after:ring-indigo-500' => $isLiveNow,
                                    'hover:text-indigo-700' => ! $isLiveNow,
                                ])>{{ $event['name'] }}@if ($event['subject'] ?? null) ({{ $event['subject'] }})@endif</a>
                                @if ($isLiveNow)
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700 ring-1 ring-emerald-200">
                                        <span class="size-1.5 animate-pulse rounded-full bg-emerald-500 motion-reduce:animate-none" aria-hidden="true"></span>
                                        Live
                                    </span>
                                @endif
                            </div>
                            <p class="mt-0.5 text-slate-600">{{ $event['endsAt'] === null ? $event['startsAt']->copy()->setTimezone(config('vgames.site_timezone'))->format('j M, g:i A') : Format::range($event['startsAt'], $event['endsAt']) }}@if ($event['lobbyOpensAt'] ?? null) · Lobby opens {{ $event['lobbyOpensAt']->copy()->setTimezone(config('vgames.site_timezone'))->format('g:i A') }}@endif</p>
                        </div>
                        @if ($isLiveNow)
                            <span aria-hidden="true" class="flex size-7 shrink-0 items-center justify-center rounded-full bg-emerald-600 text-white">
                                <svg class="size-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 5l5 5-5 5"/></svg>
                            </span>
                        @endif
                    </li>
                @endforeach
            </ul>
            <p class="mt-2 text-xs text-slate-500">All times are in IST</p>
        @endif
    </section>

    <section aria-labelledby="games-heading">
        <div class="mb-5 flex items-end justify-between gap-4">
            <h2 id="games-heading" class="text-2xl font-bold text-slate-900">Games</h2>
            @if ($games->isNotEmpty())
                <p class="text-sm text-slate-600">All times are in IST</p>
            @endif
        </div>

        @if ($games->isEmpty())
            <p class="rounded-2xl border border-dashed border-slate-300 bg-white/60 p-10 text-center text-sm text-slate-500">
                No games are available yet.
            </p>
        @else
            <div class="game-cards">
                <div class="game-cards-grid">
                    @foreach ($games as $card)
                        <x-game-card :game="$card['game']" :subject="$card['subject']" :url="$card['url']" :starts-at="$card['startsAt']" :ends-at="$card['endsAt']"
                            :is-live="$card['isLive']" :shows-practice="$card['showsPractice']" :is-multiplayer="$card['isMultiplayer']"
                            :shows-countdown="$card['showsCountdown']" :is-featured="$loop->first && $card['isLive']" />
                    @endforeach
                </div>
            </div>
        @endif
    </section>

    @php
        // Most recently finished first; Quiz Clash is slotted in by when its session ended.
        $resultBoards = $boards->map(fn ($board) => [
            'finishedAt' => $board['round']->ends_at,
            'url' => route('leaderboards.show', $board['round']->game),
            'title' => $board['round']->game->name.($board['subject'] ? ' ('.$board['subject'].')' : ''),
            'subtitle' => 'Round of '.\App\Support\Format::local($board['round']->starts_at),
            'rows' => $board['rows'],
            'firstSolve' => $board['round']->game->ranksFirstSolve(),
        ]);

        if ($quizClashBoard) {
            $resultBoards->push([
                'finishedAt' => $quizClashBoard['session']->endsAt(),
                'url' => route('leaderboards.show', 'quiz-clash'),
                'title' => 'Quiz Clash',
                'subtitle' => $quizClashBoard['session']->title.' · '.\App\Support\Format::local($quizClashBoard['session']->starts_at),
                'rows' => $quizClashBoard['rows'],
            ]);
        }

        $resultBoards = $resultBoards->sortByDesc(fn ($board) => $board['finishedAt']->getTimestamp())->values();
    @endphp

    @if ($resultBoards->isNotEmpty())
        <section aria-labelledby="boards-heading" class="mt-14">
            <div class="mb-5 flex items-end justify-between gap-4">
                <h2 id="boards-heading" class="text-2xl font-bold text-slate-900">Latest results</h2>            </div>

            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($resultBoards as $board)
                    <div class="card group relative p-6 transition hover:-translate-y-0.5 hover:border-indigo-300 hover:shadow-md motion-reduce:transition-none motion-reduce:hover:translate-y-0">
                        <span aria-hidden="true" class="absolute right-4 top-4 flex h-7 w-7 items-center justify-center rounded-full bg-slate-100 text-slate-500 transition group-hover:bg-indigo-600 group-hover:text-white">
                            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 5l5 5-5 5"/></svg>
                        </span>
                        <h3 class="pr-10 text-lg font-bold">
                            <a href="{{ $board['url'] }}" class="transition after:absolute after:inset-0 after:rounded-[inherit] group-hover:text-indigo-700 focus-visible:outline-none focus-visible:after:ring-2 focus-visible:after:ring-indigo-500">{{ $board['title'] }}</a>
                        </h3>
                        <p class="mt-0.5 text-xs text-slate-500">{{ $board['subtitle'] }}</p>

                        <ol class="mt-4 divide-y divide-slate-100 text-sm">
                            @foreach ($board['rows'] as $row)
                                <li class="flex items-center justify-between gap-3 py-2">
                                    <span class="flex min-w-0 items-center gap-2.5">
                                        <span @class([
                                            'rank-badge',
                                            'bg-amber-100 text-amber-800 ring-1 ring-amber-200' => $row['rank'] === 1,
                                            'bg-slate-100 text-slate-700 ring-1 ring-slate-200' => $row['rank'] === 2,
                                            'bg-orange-100 text-orange-800 ring-1 ring-orange-200' => $row['rank'] === 3,
                                            'text-slate-400' => $row['rank'] > 3,
                                        ])>{{ $row['rank'] }}</span>
                                        <span class="truncate font-medium text-slate-800">{{ $row['name'] }}</span>
                                    </span>
                                    @if (($board['firstSolve'] ?? false) && ($row['solved_at'] ?? null))
                                        <span class="shrink-0 font-semibold tabular-nums text-slate-900">{{ \Illuminate\Support\Carbon::parse($row['solved_at'])->setTimezone(config('vgames.site_timezone'))->format('g:i:s A') }}</span>
                                    @else
                                        <span class="shrink-0 font-semibold tabular-nums text-slate-900">{{ $row['score'] }}</span>
                                    @endif
                                </li>
                            @endforeach
                        </ol>
                    </div>
                @endforeach
            </div>
        </section>
    @endif
@endsection
