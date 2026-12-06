@extends('layouts.app', ['title' => 'Log in'])

@section('content')
    <x-auth-card title="Log in">
        <form method="POST" action="{{ route('login.store') }}" class="space-y-4">
            @csrf
            <x-field name="email" label="Email" type="email" autocomplete="email" required autofocus />
            <x-field name="password" label="Password" type="password" autocomplete="current-password" required />

            <div class="flex items-center justify-between text-sm">
                <label class="inline-flex items-center gap-2 text-slate-700">
                    <input type="checkbox" name="remember" class="checkbox">
                    Remember me
                </label>
                <a href="{{ route('password.request') }}" class="link">Forgot password?</a>
            </div>

            @include('partials.turnstile')

            <x-button>Log in</x-button>
        </form>

        <p class="mt-6 border-t border-slate-100 pt-5 text-center text-sm text-slate-600">
            New here? <a href="{{ route('register') }}" class="link">Create an account</a>
        </p>
    </x-auth-card>
@endsection
