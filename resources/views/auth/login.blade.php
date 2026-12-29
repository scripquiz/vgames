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

        <details class="mt-5 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-700">
            <summary class="cursor-pointer font-medium text-slate-800">Saved password not working?</summary>
            <div class="mt-3 space-y-3">
                <p>Your browser may be filling in an old password. Clear the password box and type it again, or tap the eye button to check it. To delete the old saved password:</p>
                <ul class="list-disc space-y-1.5 pl-5">
                    <li><strong>Android Chrome:</strong> menu (⋮) → Settings → Password Manager → find this site → Delete.</li>
                    <li><strong>Samsung Internet:</strong> menu (☰) → Settings → Personal browsing data → Usernames and passwords → find this site → Delete.</li>
                    <li><strong>iPhone / iPad:</strong> open the Passwords app (or Settings → Passwords) → find this site → Delete Password.</li>
                    <li><strong>Computer Chrome:</strong> go to <code>chrome://password-manager</code> → find this site → Delete.</li>
                </ul>
                <p>Opened this page from WhatsApp or Instagram? Open it in Chrome or Safari instead. The security check may not work inside those apps.</p>            </div>
        </details>

        <p class="mt-6 border-t border-slate-100 pt-5 text-center text-sm text-slate-600">
            New here? <a href="{{ route('register') }}" class="link">Create an account</a>
        </p>
    </x-auth-card>
@endsection
