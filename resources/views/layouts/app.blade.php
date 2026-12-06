<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ isset($title) ? $title.' · ' : '' }}{{ config('app.name', 'Viviliam Games') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
    <header class="border-b border-slate-200 bg-white">
        <nav class="mx-auto flex max-w-5xl items-center justify-between px-4 py-3">
            <a href="{{ route('home') }}" class="text-lg font-bold tracking-tight text-indigo-700">Viviliam Games</a>
            <div class="flex items-center gap-4 text-sm">
                @auth
                    <a href="{{ route('profile') }}" class="hover:text-indigo-700">Profile</a>
                    @if (auth()->user()->isAdmin())
                        <a href="{{ url('/admin') }}" class="hover:text-indigo-700">Admin</a>
                    @endif
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="hover:text-indigo-700">Log out</button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="hover:text-indigo-700">Log in</a>
                    <a href="{{ route('register') }}" class="rounded-md bg-indigo-600 px-3 py-1.5 font-medium text-white hover:bg-indigo-700">Register</a>
                @endauth
            </div>
        </nav>
    </header>

    <main class="mx-auto max-w-5xl px-4 py-8">
        @if (session('status'))
            <div class="mb-6 rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">
                {{ \App\Support\StatusMessages::for(session('status')) }}
            </div>
        @endif

        @yield('content')
    </main>

    <footer class="mx-auto max-w-5xl px-4 py-8 text-center text-xs text-slate-500">
        &copy; {{ now()->year }} Viviliam Games
    </footer>

    @stack('scripts')
</body>
</html>
