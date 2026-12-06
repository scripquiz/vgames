@extends('layouts.app', ['title' => 'Privacy policy'])

@section('content')
    <article class="mx-auto max-w-2xl space-y-4 rounded-lg border border-slate-200 bg-white p-6 text-sm leading-relaxed shadow-sm sm:text-base">
        <h1 class="text-2xl font-bold tracking-tight">Privacy policy</h1>
        <p class="text-xs text-slate-500">Placeholder text. Have it reviewed before launch.</p>

        <h2 class="pt-2 text-lg font-semibold">What we collect</h2>
        <p>When you register we store your full name, leaderboard name, email address, mobile number, country and password (hashed). When you play we store your scores, timings and the game data needed to verify them. For guests we store a one-way hash of the IP address and browser to count attempts.</p>

        <h2 class="pt-2 text-lg font-semibold">How we use it</h2>
        <p>We use your details to run the games, verify accounts, rank scores and, if you opt in, send reminders and results on WhatsApp. Only your leaderboard name is shown publicly.</p>

        <h2 class="pt-2 text-lg font-semibold">Deleting your account</h2>
        <p>You can delete your account from your profile page. Your name is removed from all leaderboards. We may keep limited records where the law requires it.</p>

        <h2 class="pt-2 text-lg font-semibold">Contact</h2>
        <p>Questions about your data? Contact the site's support team.</p>
    </article>
@endsection
