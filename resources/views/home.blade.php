@extends('layouts.app')

@section('content')
    @use('App\Support\Format')

    <section class="py-8 text-center sm:py-12">
        <h1 class="text-3xl font-bold tracking-tight sm:text-5xl">Viviliam Games</h1>
        <p class="mx-auto mt-4 max-w-xl text-base text-slate-600 sm:text-lg">
            A new puzzle every day. Play each round from 6 PM to 6 PM IST and climb the leaderboard.
        </p>

        <div class="mt-6 flex flex-wrap justify-center gap-3">
            @auth
                <a href="{{ route('profile') }}" class="rounded-md bg-indigo-600 px-5 py-2.5 font-medium text-white hover:bg-indigo-700">Go to your profile</a>
            @else
                <a href="{{ route('register') }}" class="rounded-md bg-indigo-600 px-5 py-2.5 font-medium text-white hover:bg-indigo-700">Create an account</a>
                <a href="{{ route('login') }}" class="rounded-md border border-slate-300 bg-white px-5 py-2.5 font-medium hover:bg-slate-50">Log in</a>
            @endauth
        </div>
    </section>

    <section aria-labelledby="today-heading">
        <h2 id="today-heading" class="mb-4 text-xl font-semibold">Today's games</h2>

        @if ($live->isEmpty())
            <p class="rounded-lg border border-dashed border-slate-300 bg-white p-6 text-center text-sm text-slate-500">
                No games are running right now. The next round starts at 6 PM IST.
            </p>
        @else
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($live as $round)
                    <a href="{{ route('games.show', $round->game) }}"
                        class="group flex flex-col rounded-lg border border-slate-200 bg-white p-5 shadow-sm transition hover:border-indigo-300 hover:shadow">
                        <h3 class="text-lg font-semibold group-hover:text-indigo-700">{{ $round->game->name }}</h3>
                        @if ($round->game->description)
                            <p class="mt-1 line-clamp-2 text-sm text-slate-600">{{ $round->game->description }}</p>
                        @endif
                        <p class="mt-4 text-sm text-slate-500">
                            Ends in
                            <span class="font-mono font-medium text-slate-900" data-countdown="{{ $round->ends_at->toIso8601String() }}">{{ Format::local($round->ends_at) }}</span>
                        </p>
                        <span class="mt-4 inline-flex w-fit rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white group-hover:bg-indigo-700">Play</span>
                    </a>
                @endforeach
            </div>
        @endif
    </section>

    @if ($boards->isNotEmpty())
        <section aria-labelledby="boards-heading" class="mt-10">
            <div class="mb-4 flex items-baseline justify-between">
                <h2 id="boards-heading" class="text-xl font-semibold">Latest results</h2>
                <a href="{{ route('leaderboards.index') }}" class="text-sm text-indigo-700 hover:underline">All leaderboards</a>
            </div>

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($boards as $board)
                    <div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
                        <h3 class="font-semibold">
                            <a href="{{ route('leaderboards.show', $board['round']->game) }}" class="hover:text-indigo-700">{{ $board['round']->game->name }}</a>
                        </h3>
                        <p class="text-xs text-slate-500">Round of {{ $board['round']->play_date->format('j M Y') }}</p>

                        @if ($board['rows'] === [])
                            <p class="mt-3 text-sm text-slate-500">Nobody was ranked in this round.</p>
                        @else
                            <ol class="mt-3 space-y-1 text-sm">
                                @foreach ($board['rows'] as $row)
                                    <li class="flex justify-between gap-2">
                                        <span class="truncate"><span class="inline-block w-6 text-slate-500">{{ $row['rank'] }}.</span>{{ $row['name'] }}</span>
                                        <span class="shrink-0 font-mono">{{ $row['score'] }}</span>
                                    </li>
                                @endforeach
                            </ol>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
    @endif
@endsection
