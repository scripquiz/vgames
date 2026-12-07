@extends('layouts.app', ['title' => 'Rules'])

@section('content')
    <article class="card mx-auto max-w-2xl space-y-4 p-6 text-sm leading-relaxed text-slate-700 sm:p-10 sm:text-base">
        <h1 class="text-3xl font-extrabold text-slate-900 sm:text-4xl">Rules</h1>

        @if ($paragraphs !== [])
            @foreach ($paragraphs as $paragraph)
                <p>{!! nl2br(e($paragraph)) !!}</p>
            @endforeach
        @else
            <p>Each game has one round a day. A round opens at 6 PM IST and closes at 6 PM IST the next day. Every player gets the same puzzle.</p>
            <p>To appear on a leaderboard you need a verified email address and an account approved by our team. Without one you can still play in Practice mode.</p>
            <p>Each game sets how many Live attempts you get per round and whether your first or your best attempt counts. Ties are broken by the faster time.</p>
            <p>A game's leaderboard is hidden while its round is running and is shown once the round ends. Finishing ranks earn overall points, which add up on the weekly, monthly and all-time leaderboards.</p>
            <p>Practice mode is always available, uses a different puzzle from the Live one and never counts. Scores that look automated or tampered with may be removed, and accounts may be suspended.</p>
        @endif
    </article>
@endsection
