@extends('layouts.app', ['title' => $game->name.' leaderboard'])

@section('content')
    @use('App\Support\Format')

    <div class="mx-auto max-w-3xl space-y-6">
        <header class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">{{ $game->name }}</h1>
                @if ($round)
                    <p class="mt-1 text-sm text-slate-600">Round of {{ $round->play_date->format('j M Y') }}</p>
                @endif
            </div>
            <a href="{{ route('games.show', $game) }}" class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">
                {{ $live ? 'Play today\'s round' : 'Practise' }}
            </a>
        </header>

        @if (! $round)
            <p class="rounded-lg border border-dashed border-slate-300 bg-white p-6 text-center text-sm text-slate-500">
                The leaderboard is hidden while a round is running and appears once it ends.
                @if ($live)
                    This round ends in
                    <span class="font-mono font-medium text-slate-900" data-countdown="{{ $live->ends_at->toIso8601String() }}">{{ Format::local($live->ends_at) }}</span>.
                @endif
            </p>
        @elseif ($rows === [])
            <p class="rounded-lg border border-dashed border-slate-300 bg-white p-6 text-center text-sm text-slate-500">Nobody was ranked in this round.</p>
        @else
            <div class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="w-12 px-4 py-2">#</th>
                            <th class="px-4 py-2">Player</th>
                            <th class="px-4 py-2 text-right">Score</th>
                            <th class="hidden px-4 py-2 text-right sm:table-cell">Time</th>
                            <th class="px-4 py-2 text-right">Pts</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($rows as $row)
                            <tr @class(['bg-amber-50' => $row['rank'] === 1])>
                                <td class="px-4 py-2 text-slate-500">{{ $row['rank'] }}</td>
                                <td class="max-w-0 truncate px-4 py-2">{{ $row['name'] }}</td>
                                <td class="px-4 py-2 text-right font-mono font-medium">{{ $row['score'] }}</td>
                                <td class="hidden px-4 py-2 text-right text-slate-500 sm:table-cell">{{ Format::duration($row['duration_ms']) }}</td>
                                <td class="px-4 py-2 text-right text-slate-500">{{ $row['points'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($round->leaderboard_until)
                <p class="text-xs text-slate-500">Visible until {{ Format::local($round->leaderboard_until) }}.</p>
            @endif
        @endif

        <p class="text-sm"><a href="{{ route('leaderboards.index') }}" class="text-indigo-700 hover:underline">← All leaderboards</a></p>
    </div>
@endsection
