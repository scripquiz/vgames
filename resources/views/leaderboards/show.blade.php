@extends('layouts.app', ['title' => $game->name.' leaderboard'])

@section('content')
    @use('App\Support\Format')

    <div class="mx-auto max-w-3xl space-y-6">
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="eyebrow">Leaderboard</p>
                <h1 class="mt-2 text-3xl font-extrabold text-slate-900 sm:text-4xl">{{ $game->name }}@if ($quiz?->subject) <span class="text-slate-500">({{ $quiz->subject }})</span>@endif</h1>
                @if ($round)
                    <p class="mt-1.5 text-sm text-slate-600">Round of {{ \App\Support\Format::local($round->starts_at) }}</p>
                @endif
            </div>
            @if ($live || $game->practiceAvailable(now()))
                <a href="{{ route('games.show', $game) }}" class="btn btn-primary">
                    {{ $live ? 'Play today\'s round' : 'Practise' }}
                </a>
            @endif
        </header>

        @php($showAnswers = $quiz && request()->query('view') === 'answers')

        @if ($quiz)
            <nav class="flex gap-2" aria-label="Leaderboard views">
                <a href="{{ route('leaderboards.show', $game) }}" @class(['rounded-full px-4 py-1.5 text-sm font-semibold', 'bg-indigo-600 text-white' => ! $showAnswers, 'bg-slate-200 text-slate-700 hover:bg-slate-300' => $showAnswers]) @if (! $showAnswers) aria-current="page" @endif>Leaderboard</a>
                <a href="{{ route('leaderboards.show', [$game, 'view' => 'answers']) }}" @class(['rounded-full px-4 py-1.5 text-sm font-semibold', 'bg-indigo-600 text-white' => $showAnswers, 'bg-slate-200 text-slate-700 hover:bg-slate-300' => ! $showAnswers]) @if ($showAnswers) aria-current="page" @endif>Answers</a>
            </nav>
        @endif

        @if ($showAnswers)
            @include('leaderboards.quiz-answers', ['quiz' => $quiz])
        @elseif (! $round)
            <p class="rounded-2xl border border-dashed border-slate-300 bg-white/60 p-10 text-center text-sm leading-relaxed text-slate-500">
                The leaderboard is hidden while a round is running and appears once it ends.
                @if ($live)
                    This round ends in
                    <span class="font-semibold tabular-nums text-slate-900" data-countdown="{{ $live->ends_at->toIso8601String() }}">{{ Format::local($live->ends_at) }}</span>.
                @endif
            </p>
        @elseif ($rows === [])
            <p class="rounded-2xl border border-dashed border-slate-300 bg-white/60 p-10 text-center text-sm text-slate-500">{{ $game->ranksFirstSolve() ? 'Nobody solved this round.' : 'Nobody was ranked in this round.' }}</p>
        @elseif ($game->ranksFirstSolve())
            <div class="card overflow-hidden">
                <table class="w-full text-sm">
                    <thead class="table-head border-b border-slate-100 bg-slate-50/70">
                        <tr>
                            <th class="w-10 px-1.5 py-2.5 text-center sm:w-16 sm:px-5 sm:py-3 sm:text-left">#</th>
                            <th class="px-1.5 py-2.5 sm:px-5 sm:py-3">Player</th>
                            <th class="py-2.5 pl-1.5 pr-3 text-right sm:px-5 sm:py-3">Solved at</th>
                            <th class="hidden px-5 py-3 text-right sm:table-cell">Time taken</th>
                            <th class="hidden px-5 py-3 text-right sm:table-cell">Guesses</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($rows as $row)
                            <tr @class(['transition hover:bg-slate-50/70', 'bg-amber-50' => $row['rank'] === 1])>
                                <td class="px-1.5 py-2.5 text-center sm:px-5 sm:py-3 sm:text-left">
                                    <span @class([
                                        'rank-badge',
                                        'bg-amber-100 text-amber-800 ring-1 ring-amber-200' => $row['rank'] === 1,
                                        'bg-slate-100 text-slate-700 ring-1 ring-slate-200' => $row['rank'] === 2,
                                        'bg-orange-100 text-orange-800 ring-1 ring-orange-200' => $row['rank'] === 3,
                                        'text-slate-400' => $row['rank'] > 3,
                                    ])>{{ $row['rank'] }}</span>
                                </td>
                                <td class="break-words px-1.5 py-2.5 font-medium leading-tight text-slate-800 sm:max-w-0 sm:truncate sm:px-5 sm:py-3 sm:leading-normal">{{ $row['name'] }}</td>
                                <td class="py-2.5 pl-1.5 pr-3 text-right tabular-nums leading-tight sm:px-5 sm:py-3">
                                    <span class="block font-semibold text-slate-900">{{ ($row['solved_at'] ?? null) ? Format::local(\Illuminate\Support\Carbon::parse($row['solved_at']), 'H:i') : '—' }}</span>
                                    <span class="mt-0.5 block text-xs text-slate-500 sm:hidden">{{ $row['score'] }} {{ $row['score'] === 1 ? 'guess' : 'guesses' }} · {{ Format::duration($row['duration_ms']) }}</span>
                                </td>
                                <td class="hidden px-5 py-3 text-right tabular-nums text-slate-500 sm:table-cell">{{ Format::duration($row['duration_ms']) }}</td>
                                <td class="hidden px-5 py-3 text-right tabular-nums text-slate-500 sm:table-cell">{{ $row['score'] }} / 6</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($round->leaderboard_until)
                <p class="text-xs text-slate-500">Visible until {{ Format::local($round->leaderboard_until) }}.</p>
            @endif
        @else
            <div class="card overflow-hidden">
                <table class="w-full text-sm">
                    <thead class="table-head border-b border-slate-100 bg-slate-50/70">
                        <tr>
                            <th class="w-10 px-1.5 py-2.5 text-center sm:w-16 sm:px-5 sm:py-3 sm:text-left">#</th>
                            <th class="px-1.5 py-2.5 sm:px-5 sm:py-3">Player</th>
                            <th class="w-20 py-2.5 pl-1.5 pr-3 text-right sm:hidden">{{ $game->counts_towards_overall ? 'Score / Pts' : 'Score' }}</th>
                            <th class="hidden px-5 py-3 text-right sm:table-cell">Score</th>
                            <th class="hidden px-5 py-3 text-right sm:table-cell">Time</th>
                            @if ($game->counts_towards_overall) <th class="hidden px-5 py-3 text-right sm:table-cell">Pts</th> @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($rows as $row)
                            <tr @class(['transition hover:bg-slate-50/70', 'bg-amber-50' => $row['rank'] === 1])>
                                <td class="px-1.5 py-2.5 text-center sm:px-5 sm:py-3 sm:text-left">
                                    <span @class([
                                        'rank-badge',
                                        'bg-amber-100 text-amber-800 ring-1 ring-amber-200' => $row['rank'] === 1,
                                        'bg-slate-100 text-slate-700 ring-1 ring-slate-200' => $row['rank'] === 2,
                                        'bg-orange-100 text-orange-800 ring-1 ring-orange-200' => $row['rank'] === 3,
                                        'text-slate-400' => $row['rank'] > 3,
                                    ])>{{ $row['rank'] }}</span>
                                </td>
                                <td class="break-words px-1.5 py-2.5 font-medium leading-tight text-slate-800 sm:max-w-0 sm:truncate sm:px-5 sm:py-3 sm:leading-normal">{{ $row['name'] }}</td>
                                <td class="py-2.5 pl-1.5 pr-3 text-right tabular-nums leading-tight sm:hidden">
                                    <span class="block font-semibold text-slate-900">{{ $row['score'] }}</span>
                                    @if ($game->counts_towards_overall) <span class="mt-0.5 block text-xs text-slate-500">{{ $row['points'] }} pts</span> @endif
                                </td>
                                <td class="hidden px-5 py-3 text-right font-semibold tabular-nums text-slate-900 sm:table-cell">{{ $row['score'] }}</td>
                                <td class="hidden px-5 py-3 text-right tabular-nums text-slate-500 sm:table-cell">{{ Format::duration($row['duration_ms']) }}</td>
                                @if ($game->counts_towards_overall) <td class="hidden px-5 py-3 text-right tabular-nums text-slate-500 sm:table-cell">{{ $row['points'] }}</td> @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($round->leaderboard_until)
                <p class="text-xs text-slate-500">Visible until {{ Format::local($round->leaderboard_until) }}.</p>
            @endif
        @endif
    </div>
@endsection
