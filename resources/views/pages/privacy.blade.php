@extends('layouts.app', ['title' => 'Privacy policy'])

@section('content')
    <article class="card mx-auto max-w-2xl space-y-4 p-6 text-sm leading-relaxed text-slate-700 sm:p-10 sm:text-base">
        <h1 class="text-3xl font-extrabold text-slate-900 sm:text-4xl">Privacy policy</h1>

        <h2 class="pt-4 text-xl font-bold text-slate-900">What we collect</h2>
        <p>When you register we store your full name, email address, mobile number, country and password (hashed). When you play we store your scores, timings and the game data needed to verify them. For each Live attempt we also store a one-way hash of your IP address and browser to help detect abuse. Practice games run in your browser, and their scores are not sent to us. When you send us a message we store what you write and, if you are not signed in, your name and email address so we can reply.</p>

        <h2 class="pt-4 text-xl font-bold text-slate-900">How we use it</h2>
        <p>We use your details to run the games, verify accounts and rank scores. Only your leaderboard name is shown publicly. Leaderboard names will be assigned by the admin based on your real name.</p>

        <h2 class="pt-4 text-xl font-bold text-slate-900">Checking email addresses</h2>
        <p>To reduce undelivered emails and prevent abuse, our administrators may check whether an email address is valid and can receive mail. To do this we send only the email address to a third-party email verification provider, which processes it on our behalf under a data processing agreement. The provider stores this data in the European Union, deletes it within 15 days of submission, and does not reuse it or use it for advertising.</p>

        <h2 class="pt-4 text-xl font-bold text-slate-900">Deleting your account</h2>
        <p>You can delete your account from your profile page. Your name is removed from all leaderboards. We may keep limited records where the law requires it.</p>

        <h2 class="pt-4 text-xl font-bold text-slate-900">Contact</h2>
        <p>Questions about your data? <a href="{{ route('contact.create') }}" class="link">Contact us</a>.</p>
    </article>
@endsection
