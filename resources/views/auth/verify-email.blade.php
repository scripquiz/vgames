@extends('layouts.app', ['title' => 'Verify your email'])

@section('content')
    <x-auth-card title="Verify your email">
        <p class="text-sm leading-relaxed text-slate-600">
            We sent a verification link to <strong>{{ auth()->user()->email }}</strong>.
            Click the link in that email to continue.
        </p>

        <p class="notice mt-4 border-amber-200 bg-amber-50/80 text-amber-900">
            <strong>Can't find it? Check your spam folder.</strong>
            If it's there, mark it as "Not spam". If it isn't, send a new one below.
        </p>

        <form method="POST" action="{{ route('verification.send') }}" class="mt-6">
            @csrf
            <x-button>Resend verification email</x-button>
        </form>
    </x-auth-card>
@endsection
