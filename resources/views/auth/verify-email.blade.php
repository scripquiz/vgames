@extends('layouts.app', ['title' => 'Verify your email'])

@section('content')
    <x-auth-card title="Verify your email">
        <p class="text-sm leading-relaxed text-slate-600">
            We sent a verification link to <strong>{{ auth()->user()->email }}</strong>.
            Click the link in that email to continue. If it hasn't arrived, check your spam folder or send a new one.
        </p>

        <form method="POST" action="{{ route('verification.send') }}" class="mt-6">
            @csrf
            <x-button>Resend verification email</x-button>
        </form>
    </x-auth-card>
@endsection
