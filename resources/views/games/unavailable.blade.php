@extends('layouts.app', ['title' => 'Game unavailable'])

@section('content')
    <div class="mx-auto max-w-xl py-10 text-center">
        <p class="eyebrow">{{ $game?->name ?? 'Game' }}</p>
        <h1 class="mt-2 text-3xl font-extrabold text-slate-900 sm:text-4xl">This game is currently unavailable</h1>
        <p class="mt-3 text-slate-600">It has been switched off for now. Please check back later or try another game.</p>
        <a href="{{ route('home') }}" class="btn btn-primary mt-6">Play other games</a>
    </div>
@endsection
