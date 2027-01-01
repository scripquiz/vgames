@extends('layouts.app', ['title' => 'Leaderboards'])

@section('content')
    @use('App\Support\Format')

    <div class="space-y-12">
        <section aria-labelledby="overall-heading">
            <p class="eyebrow">Hall of fame</p>
            <h1 id="overall-heading" class="mt-2 text-3xl font-extrabold text-slate-900 sm:text-4xl">Leaderboards</h1>
            <p class="mt-2 text-slate-600">Overall points earned from finishing ranks in each round.</p>
            @if ($separateGames->isNotEmpty())
                <p class="mt-1 text-sm text-slate-500">Not included here (separate leaderboard): {{ $separateGames->join(', ', ' and ') }}.</p>
            @endif

            <nav class="mt-6 flex gap-1 rounded-full border border-slate-200/80 bg-white/70 p-1 text-sm shadow-xs sm:w-fit" aria-label="Period">
                @foreach ($periods as $p)
                    <a href="{{ route('leaderboards.index', ['period' => $p->value]) }}"
                        @if ($p === $period) aria-current="page" @endif
                        @class([
                            'flex-1 rounded-full px-4 py-1.5 text-center font-medium transition sm:flex-none',
                            'bg-slate-900 text-white shadow-sm' => $p === $period,
                            'text-slate-600 hover:bg-slate-900/5 hover:text-slate-900' => $p !== $period,
                        ])><span class="sm:hidden">{{ $p->shortLabel() }}</span><span class="hidden sm:inline">{{ $p->label() }}</span></a>
                @endforeach
            </nav>

            <div class="card mt-5 overflow-hidden">
                @if ($rows === [])
                    <p class="p-10 text-center text-sm text-slate-500">No points have been earned in this period yet.</p>
                @else
                    <table class="w-full text-sm">
                        <thead class="table-head border-b border-slate-100 bg-slate-50/70">
                            <tr>
                                <th class="w-10 px-1.5 py-2.5 text-center sm:w-16 sm:px-5 sm:py-3 sm:text-left">#</th>
                                <th class="px-1.5 py-2.5 sm:px-5 sm:py-3">Player</th>
                                <th class="w-9 px-1.5 py-2.5 text-right sm:w-auto sm:px-5 sm:py-3">Rds</th>
                                <th class="w-11 py-2.5 pl-1.5 pr-3 text-right sm:w-auto sm:px-5 sm:py-3">Pts</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($rows as $row)
                                <tr class="transition hover:bg-slate-50/70">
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
                                    <td class="px-1.5 py-2.5 text-right tabular-nums text-slate-500 sm:px-5 sm:py-3">{{ $row['rounds'] }}</td>
                                    <td class="py-2.5 pl-1.5 pr-3 text-right font-semibold tabular-nums text-slate-900 sm:px-5 sm:py-3">{{ $row['points'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </section>

        @if ($games->isNotEmpty())
            <section aria-labelledby="games-heading">
                <h2 id="games-heading" class="mb-4 text-2xl font-bold text-slate-900">Game leaderboards</h2>
                <div class="flex flex-wrap gap-2">
                    @foreach ($games as $g)
                        <a href="{{ route('leaderboards.show', $g) }}" class="rounded-full border border-slate-200 bg-white/80 px-4 py-2 text-sm font-medium text-slate-700 shadow-xs transition hover:-translate-y-px hover:border-indigo-300 hover:text-indigo-700">{{ $g->name }}</a>
                    @endforeach
                </div>
            </section>
        @endif

        <section aria-labelledby="winners-heading">
            <h2 id="winners-heading" class="mb-4 text-2xl font-bold text-slate-900">Past winners</h2>
            @if ($winners === [])
                <p class="rounded-2xl border border-dashed border-slate-300 bg-white/60 p-10 text-center text-sm text-slate-500">No rounds have finished yet.</p>
            @else
                <div class="card overflow-hidden">
                <ul class="divide-y divide-slate-100 text-sm">
                    @foreach ($winners as $w)
                        <li class="flex items-start justify-between gap-3 px-5 py-3.5 sm:items-center">
                            <div class="flex min-w-0 items-start gap-3 sm:items-center">
                                <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-amber-100 text-amber-700 ring-1 ring-amber-200" aria-hidden="true">
                                    <svg class="size-4" viewBox="0 0 20 20" fill="currentColor"><path d="M5 3h10v2h2a1 1 0 0 1 1 1v1a4 4 0 0 1-3.6 4A5 5 0 0 1 11 13.9V16h3v2H6v-2h3v-2.1A5 5 0 0 1 5.6 11 4 4 0 0 1 2 7V6a1 1 0 0 1 1-1h2V3Zm0 4H4a2 2 0 0 0 1.2 1.8A5 5 0 0 1 5 8V7Zm10 0v1c0 .3 0 .5-.1.8A2 2 0 0 0 16 7h-1Z"/></svg>
                                </span>
                                <div class="min-w-0">
                                    <p class="truncate font-semibold text-slate-800">{{ $w['name'] }}</p>
                                    <p class="text-[10px] text-slate-500 sm:text-xs">
                                        {{ $w['game'] }} ·
                                        <span class="sm:hidden">{{ $w['starts_at']->copy()->setTimezone(config('vgames.site_timezone'))->format('j M, g:i A') }}</span>
                                        <span class="hidden sm:inline">{{ Format::local($w['starts_at']) }}</span>
                                    </p>
                                </div>
                            </div>
                            <div class="shrink-0 text-right">
                                <p class="font-semibold tabular-nums text-slate-900">{{ ($w['first_solve'] ?? false) ? $w['score'].' '.str('guess')->plural($w['score']) : $w['score'] }}</p>
                                <p class="hidden text-xs text-slate-500 sm:block">{{ Format::duration($w['duration_ms']) }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
                    <p class="border-t border-slate-100 px-5 py-2.5 text-center text-[10px] text-slate-500 sm:hidden">All times are in IST</p>
                </div>
            @endif
        </section>
    </div>
@endsection
