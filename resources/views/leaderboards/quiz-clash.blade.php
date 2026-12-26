@extends('layouts.app', ['title' => $game->name.' leaderboard'])

@section('content')
    @use('App\Support\Format')

    <div class="mx-auto max-w-3xl space-y-6">
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="eyebrow">Leaderboard</p>
                <h1 class="mt-2 text-3xl font-extrabold text-slate-900 sm:text-4xl">{{ $game->name }}</h1>
                @if ($session)
                    <p class="mt-1.5 text-sm text-slate-600">{{ $session->title }} · {{ Format::local($session->starts_at) }}</p>
                @endif
            </div>
            @if ($playable)
                <a href="{{ route('quiz-clash.show') }}" class="btn btn-primary">Play now</a>
            @endif
        </header>

        @if (! $session)
            <p class="rounded-2xl border border-dashed border-slate-300 bg-white/60 p-10 text-center text-sm leading-relaxed text-slate-500">
                @if ($playable)
                    A Quiz Clash is on now. The results appear here once it ends.
                @else
                    No results yet. The leaderboard appears here after the next Quiz Clash ends.
                @endif
            </p>
        @elseif ($hidden)
            <p class="rounded-2xl border border-dashed border-slate-300 bg-white/60 p-10 text-center text-sm text-slate-500">The results of this game are hidden.</p>
        @elseif ($rows === [])
            <p class="rounded-2xl border border-dashed border-slate-300 bg-white/60 p-10 text-center text-sm text-slate-500">Nobody was ranked in this game.</p>
        @else
            <div class="card overflow-hidden">
                <table class="w-full text-sm">
                    <thead class="table-head border-b border-slate-100 bg-slate-50/70">
                        <tr>
                            <th class="w-10 px-1.5 py-2.5 text-center sm:w-16 sm:px-5 sm:py-3 sm:text-left">#</th>
                            <th class="px-1.5 py-2.5 sm:px-5 sm:py-3">Player</th>
                            <th class="w-20 py-2.5 pl-1.5 pr-3 text-right sm:hidden">Score / Time</th>
                            <th class="hidden px-5 py-3 text-right sm:table-cell">Score</th>
                            <th class="hidden px-5 py-3 text-right sm:table-cell">Time</th>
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
                                    <span class="mt-0.5 block text-xs text-slate-500">{{ Format::duration($row['total_ms']) }}</span>
                                </td>
                                <td class="hidden px-5 py-3 text-right font-semibold tabular-nums text-slate-900 sm:table-cell">{{ $row['score'] }}</td>
                                <td class="hidden px-5 py-3 text-right tabular-nums text-slate-500 sm:table-cell">{{ Format::duration($row['total_ms']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="text-xs text-slate-500">Time is the total time taken on correct answers. Shown until the next Quiz Clash starts.</p>
        @endif
    </div>
@endsection
