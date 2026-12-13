@extends('layouts.app', ['title' => 'Terms of use'])

@section('content')
    <article class="card mx-auto max-w-2xl space-y-4 p-6 text-sm leading-relaxed text-slate-700 sm:p-10 sm:text-base">
        <h1 class="text-3xl font-extrabold text-slate-900 sm:text-4xl">Terms of use</h1>

        <p>By using Viviliam Games you agree to these terms. If you don't agree, please don't use the site.</p>

        <h2 class="pt-4 text-xl font-bold text-slate-900">Accounts</h2>
        <p>One account per person. Keep your password safe. We may approve, refuse, suspend or remove accounts at our discretion, including for cheating or abuse. Leaderboard names are assigned by the admin based on your real name.</p>

        <h2 class="pt-4 text-xl font-bold text-slate-900">Fair play</h2>
        <p>Don't use bots, scripts, modified clients or multiple accounts. Scores we believe were not earned fairly may be removed without notice, and leaderboards may be recalculated.</p>

        <h2 class="pt-4 text-xl font-bold text-slate-900">The service</h2>
        <p>The games are provided as they are. We may change, pause or end games, rounds or features at any time. See the <a href="{{ route('pages.rules') }}" class="link">rules</a> for how rounds and scoring work.</p>
    </article>
@endsection
