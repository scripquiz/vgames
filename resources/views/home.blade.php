@extends('layouts.app')

@section('content')
    <section class="py-12 text-center">
        <h1 class="text-4xl font-bold tracking-tight sm:text-5xl">Viviliam Games</h1>
        <p class="mx-auto mt-4 max-w-xl text-lg text-slate-600">
            A new puzzle every day. Play each round from 6 PM to 6 PM IST and climb the leaderboard.
        </p>

        <div class="mt-8 flex justify-center gap-3">
            @auth
                <a href="{{ route('profile') }}" class="rounded-md bg-indigo-600 px-5 py-2.5 font-medium text-white hover:bg-indigo-700">Go to your profile</a>
            @else
                <a href="{{ route('register') }}" class="rounded-md bg-indigo-600 px-5 py-2.5 font-medium text-white hover:bg-indigo-700">Create an account</a>
                <a href="{{ route('login') }}" class="rounded-md border border-slate-300 bg-white px-5 py-2.5 font-medium hover:bg-slate-50">Log in</a>
            @endauth
        </div>
    </section>
@endsection
