@extends('layouts.app', ['title' => 'Forgot password'])

@section('content')
    <x-auth-card title="Forgot your password?">
        <p class="mb-4 text-sm text-slate-600">Enter your email address and we will send you a link to choose a new password.</p>

        <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
            @csrf
            <x-field name="email" label="Email" type="email" autocomplete="email" required autofocus />

            @include('partials.turnstile')

            <x-button>Email reset link</x-button>
        </form>

        <p class="mt-6 text-center text-sm">
            <a href="{{ route('login') }}" class="text-indigo-700 hover:underline">Back to log in</a>
        </p>
    </x-auth-card>
@endsection
