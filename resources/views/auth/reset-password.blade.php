@extends('layouts.app', ['title' => 'Reset password'])

@section('content')
    <x-auth-card title="Choose a new password">
        <form method="POST" action="{{ route('password.update') }}" class="space-y-4">
            @csrf
            <input type="hidden" name="token" value="{{ $request->route('token') }}">
            <x-field name="email" label="Email" type="email" :value="$request->input('email')" autocomplete="email" required />
            <x-field name="password" label="New password" type="password" autocomplete="new-password" required autofocus />
            <x-field name="password_confirmation" label="Confirm new password" type="password" autocomplete="new-password" required />

            <x-button>Reset password</x-button>
        </form>
    </x-auth-card>
@endsection
