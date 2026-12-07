@extends('layouts.app', ['title' => 'Privacy policy'])

@section('content')
    <article class="card mx-auto max-w-2xl space-y-4 p-6 text-sm leading-relaxed text-slate-700 sm:p-10 sm:text-base">
        <h1 class="text-3xl font-extrabold text-slate-900 sm:text-4xl">Privacy policy</h1>
        <p class="notice border-amber-200 bg-amber-50/80 text-xs text-amber-900">Placeholder text. Have it reviewed before launch.</p>

        <h2 class="pt-4 text-xl font-bold text-slate-900">What we collect</h2>
        <p>When you register we store your full name, leaderboard name, email address, mobile number, country and password (hashed). When you play we store your scores, timings and the game data needed to verify them. For each Live attempt we also store a one-way hash of your IP address and browser to help detect abuse. Practice games run in your browser, and their scores are not sent to us.</p>

        <h2 class="pt-4 text-xl font-bold text-slate-900">How we use it</h2>
        <p>We use your details to run the games, verify accounts and rank scores. Only your leaderboard name is shown publicly. Joining our WhatsApp group is optional. If you previously opted in to WhatsApp updates on this site, you can withdraw by contacting the site's support team.</p>

        <h2 class="pt-4 text-xl font-bold text-slate-900">Deleting your account</h2>
        <p>You can delete your account from your profile page. Your name is removed from all leaderboards. We may keep limited records where the law requires it.</p>

        <h2 class="pt-4 text-xl font-bold text-slate-900">Contact</h2>
        <p>Questions about your data? Contact the site's support team.</p>
    </article>
@endsection
