@extends('layouts.app', ['title' => 'Terms of use'])

@section('content')
    <article class="mx-auto max-w-2xl space-y-4 rounded-lg border border-slate-200 bg-white p-6 text-sm leading-relaxed shadow-sm sm:text-base">
        <h1 class="text-2xl font-bold tracking-tight">Terms of use</h1>
        <p class="text-xs text-slate-500">Placeholder text. Have it reviewed before launch.</p>

        <p>By using Viviliam Games you agree to these terms. If you don't agree, please don't use the site.</p>

        <h2 class="pt-2 text-lg font-semibold">Accounts</h2>
        <p>One account per person. Keep your password safe. We may approve, refuse, suspend or remove accounts at our discretion, including for cheating, abuse or a misleading leaderboard name.</p>

        <h2 class="pt-2 text-lg font-semibold">Fair play</h2>
        <p>Don't use bots, scripts, modified clients or multiple accounts. Scores we believe were not earned fairly may be removed without notice, and leaderboards may be recalculated.</p>

        <h2 class="pt-2 text-lg font-semibold">The service</h2>
        <p>The games are provided as they are. We may change, pause or end games, rounds or features at any time. See the <a href="{{ route('pages.rules') }}" class="text-indigo-700 underline">rules</a> for how rounds and scoring work.</p>
    </article>
@endsection
