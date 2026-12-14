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
            <ul class="mt-3 divide-y divide-slate-200 rounded-2xl border border-slate-200 bg-white">
                @foreach ($today as $event)
                    <li class="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                        <div>
                            <a href="{{ route('games.show', $event->game) }}" class="font-semibold text-slate-900 hover:text-indigo-700">{{ $event->game->name }}</a>
                            <p class="mt-0.5 text-slate-600">{{ Format::range($event->starts_at, $event->ends_at) }}</p>
                        </div>
                        @if ($event->starts_at <= now())
                            <span class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700 ring-1 ring-emerald-200">Live</span>
                        @endif
                    </li>
                @endforeach
            </ul>
            <p class="mt-2 text-xs text-slate-500">All times are in IST</p>
        @endif
    </section>

    @if ($quizClash)
        <section aria-labelledby="qc-heading">
            <a href="{{ route('quiz-clash.show') }}" class="card block p-6 transition hover:-translate-y-1 hover:border-indigo-200">
                <span class="eyebrow">Live multiplayer</span>
                <h2 id="qc-heading" class="mt-1 text-2xl font-bold text-slate-900">Quiz Clash</h2>
                <p class="mt-1 text-sm text-slate-600">
                    {{ $quizClash->title }} starts {{ $quizClash->starts_at->setTimezone(config('vgames.site_timezone'))->format('j M, g:i A') }}. Lobby opens 5 minutes before.
                </p>
            </a>
        </section>
    @endif

    <section aria-labelledby="games-heading">
        <div class="mb-5 flex items-end justify-between gap-4">
            <h2 id="games-heading" class="text-2xl font-bold text-slate-900">Games</h2>
        </div>

        @if ($games->isEmpty())
            <p class="rounded-2xl border border-dashed border-slate-300 bg-white/60 p-10 text-center text-sm text-slate-500">
                No games are available yet.
            </p>
        @else
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($games as ['game' => $game, 'round' => $round, 'isLive' => $isLive])
                    <a href="{{ route('games.show', $game) }}"
                        class="card group relative flex flex-col overflow-hidden p-6 transition duration-200 hover:-translate-y-1 hover:border-indigo-200 hover:shadow-[0_20px_40px_-20px_rgb(79_70_229/0.35)]">
                        <span class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-indigo-500 via-violet-500 to-pink-400 opacity-80" aria-hidden="true"></span>
                        @if ($isLive)
                            <span class="inline-flex w-fit items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700 ring-1 ring-emerald-200">
                                <span class="size-1.5 animate-pulse rounded-full bg-emerald-500" aria-hidden="true"></span>
                                Live
                            </span>
                        @elseif ($game->practice_availability->isOpen($isLive))
                            <span class="inline-flex w-fit items-center rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-medium text-blue-700 ring-1 ring-blue-200">Practice</span>
                        @endif
                        <h3 class="mt-4 text-xl font-bold text-slate-900 transition group-hover:text-indigo-700">{{ $game->name }}</h3>
                        @if ($game->description)
                            <p class="mt-1.5 line-clamp-2 text-sm leading-relaxed text-slate-600">{{ $game->description }}</p>
                        @endif
                        <div class="mt-auto flex items-end justify-between gap-3 pt-6">
                            <p class="text-xs text-slate-500">
                                @if ($isLive)
                                    Ends in
                                    <span class="mt-0.5 block text-sm font-semibold text-slate-900 tabular-nums" data-countdown="{{ $round->ends_at->toIso8601String() }}" data-countdown-reload>{{ Format::local($round->ends_at) }}</span>
                                @elseif ($round?->showsCountdown())
                                    Live starts in
                                    <span class="mt-0.5 block text-sm font-semibold text-slate-900 tabular-nums" data-countdown="{{ $round->starts_at->toIso8601String() }}" data-countdown-reload>{{ Format::local($round->starts_at) }}</span>
                                @elseif ($round)
                                    Next live:
                                    <span class="mt-0.5 block text-sm font-semibold text-slate-900">{{ Format::local($round->starts_at) }}</span>
                                @else
                                    Not scheduled yet
                                @endif
                            </p>
                            <span class="btn btn-primary px-4 py-2 group-hover:bg-indigo-600">
                                Play
                                <svg class="size-3.5 transition group-hover:translate-x-0.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M7.2 4.2a1 1 0 0 1 1.4 0l5 5a1 1 0 0 1 0 1.4l-5 5a1 1 0 0 1-1.4-1.4L11.5 10 7.2 5.7a1 1 0 0 1 0-1.5Z" clip-rule="evenodd"/></svg>
                            </span>
                        </div>
                    </a>
                @endforeach
            </div>
        @endif
    </section>

    @if ($boards->isNotEmpty())
        <section aria-labelledby="boards-heading" class="mt-14">
            <div class="mb-5 flex items-end justify-between gap-4">
                <h2 id="boards-heading" class="text-2xl font-bold text-slate-900">Latest results</h2>            </div>

            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($boards as $board)
                    <div class="card p-6">
                        <h3 class="text-lg font-bold">
                            <a href="{{ route('leaderboards.show', $board['round']->game) }}" class="transition hover:text-indigo-700">{{ $board['round']->game->name }}</a>
                        </h3>
                        <p class="mt-0.5 text-xs text-slate-500">Round of {{ \App\Support\Format::local($board['round']->starts_at) }}</p>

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
                                    <span class="shrink-0 font-semibold tabular-nums text-slate-900">{{ $row['score'] }}</span>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                @endforeach
            </div>
        </section>
    @endif
@endsection
