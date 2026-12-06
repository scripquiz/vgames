@extends('layouts.app', ['title' => 'Leaderboards'])

@section('content')
    @use('App\Support\Format')

    <div class="space-y-10">
        <section aria-labelledby="overall-heading">
            <h1 id="overall-heading" class="text-2xl font-bold tracking-tight sm:text-3xl">Leaderboards</h1>
            <p class="mt-1 text-sm text-slate-600">Overall points earned from finishing ranks in each round.</p>

            <nav class="mt-4 flex gap-1 rounded-lg bg-slate-200 p-1 text-sm sm:w-fit" aria-label="Period">
                @foreach ($periods as $p)
                    <a href="{{ route('leaderboards.index', ['period' => $p->value]) }}"
                        @if ($p === $period) aria-current="page" @endif
                        @class([
                            'flex-1 rounded-md px-4 py-1.5 text-center font-medium sm:flex-none',
                            'bg-white shadow-sm text-slate-900' => $p === $period,
                            'text-slate-600 hover:text-slate-900' => $p !== $period,
                        ])>{{ $p->label() }}</a>
                @endforeach
            </nav>

            <div class="mt-4 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                @if ($rows === [])
                    <p class="p-6 text-center text-sm text-slate-500">No points have been earned in this period yet.</p>
                @else
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="w-12 px-4 py-2">#</th>
                                <th class="px-4 py-2">Player</th>
                                <th class="px-4 py-2 text-right">Rounds</th>
                                <th class="px-4 py-2 text-right">Points</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($rows as $row)
                                <tr>
                                    <td class="px-4 py-2 text-slate-500">{{ $row['rank'] }}</td>
                                    <td class="max-w-0 truncate px-4 py-2">{{ $row['name'] }}</td>
                                    <td class="px-4 py-2 text-right text-slate-500">{{ $row['rounds'] }}</td>
                                    <td class="px-4 py-2 text-right font-mono font-medium">{{ $row['points'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </section>

        @if ($games->isNotEmpty())
            <section aria-labelledby="games-heading">
                <h2 id="games-heading" class="mb-3 text-xl font-semibold">Game leaderboards</h2>
                <div class="flex flex-wrap gap-2">
                    @foreach ($games as $g)
                        <a href="{{ route('leaderboards.show', $g) }}" class="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm hover:border-indigo-300 hover:text-indigo-700">{{ $g->name }}</a>
                    @endforeach
                </div>
            </section>
        @endif

        <section aria-labelledby="winners-heading">
            <h2 id="winners-heading" class="mb-3 text-xl font-semibold">Past winners</h2>
            @if ($winners === [])
                <p class="rounded-lg border border-dashed border-slate-300 bg-white p-6 text-center text-sm text-slate-500">No rounds have finished yet.</p>
            @else
                <ul class="divide-y divide-slate-100 overflow-hidden rounded-lg border border-slate-200 bg-white text-sm shadow-sm">
                    @foreach ($winners as $w)
                        <li class="flex items-center justify-between gap-3 px-4 py-2.5">
                            <div class="min-w-0">
                                <p class="truncate font-medium">{{ $w['name'] }}</p>
                                <p class="text-xs text-slate-500">{{ $w['game'] }} · {{ \Carbon\Carbon::parse($w['play_date'])->format('j M Y') }}</p>
                            </div>
                            <div class="shrink-0 text-right">
                                <p class="font-mono">{{ $w['score'] }}</p>
                                <p class="text-xs text-slate-500">{{ Format::duration($w['duration_ms']) }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
@endsection
