@extends('layouts.app', ['title' => 'Rules'])

@section('content')
    <article class="mx-auto max-w-2xl space-y-4 rounded-lg border border-slate-200 bg-white p-6 text-sm leading-relaxed shadow-sm sm:text-base">
        <h1 class="text-2xl font-bold tracking-tight">Rules</h1>

        @if ($paragraphs !== [])
            @foreach ($paragraphs as $paragraph)
                <p>{!! nl2br(e($paragraph)) !!}</p>
            @endforeach
        @else
            <p>Each game has one round a day. A round opens at 6 PM IST and closes at 6 PM IST the next day. Every player gets the same puzzle.</p>
            <p>To appear on a leaderboard you need a verified email address and an account approved by our team. Guests can play, but their scores are not ranked.</p>
            <p>Each game sets how many attempts you get per round and whether your first or your best attempt counts. Ties are broken by the faster time.</p>
            <p>A game's leaderboard is hidden while its round is running and is shown once the round ends. Finishing ranks earn overall points, which add up on the weekly, monthly and all-time leaderboards.</p>
            <p>Practice mode is always available and never counts. Scores that look automated or tampered with may be removed, and accounts may be suspended.</p>
        @endif
    </article>
@endsection
