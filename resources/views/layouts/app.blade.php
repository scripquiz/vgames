<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ isset($title) ? $title.' · ' : '' }}{{ config('app.name', 'Viviliam Games') }}</title>
    <meta name="description" content="{{ $metaDescription ?? 'Join scheduled game rounds, practise games, and compete for a place on the Viviliam Games leaderboard.' }}">
    <link rel="canonical" href="{{ url()->current() }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ config('app.name', 'Viviliam Games') }}">
    <meta property="og:title" content="{{ isset($title) ? $title.' · ' : '' }}{{ config('app.name', 'Viviliam Games') }}">
    <meta property="og:description" content="{{ $metaDescription ?? 'Join scheduled game rounds, practise games, and compete for a place on the Viviliam Games leaderboard.' }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:image" content="{{ $ogImage ?? asset('images/og-image.png') }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="{{ $ogImageAlt ?? 'Viviliam Games: play, compete, climb the leaderboard.' }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:image" content="{{ $ogImage ?? asset('images/og-image.png') }}">
    <meta name="theme-color" content="#f8f7f4">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" href="/favicon.ico?v=6" sizes="48x48">
    <link rel="icon" href="/favicon.png?v=6" type="image/png" sizes="96x96">
    <link rel="apple-touch-icon" href="/icons/app-apple-180.png">
    <meta name="apple-mobile-web-app-title" content="Viviliam Games">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,400..800&family=Instrument+Sans:wght@400..700&family=Anek+Tamil:wght@400..800&display=swap" rel="stylesheet">
    @include('partials.theme-script')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @production
        <script defer src="https://cloud.umami.is/script.js" data-website-id="374c97f2-9b91-4632-be85-1aa2c195f6cf"></script>
    @endproduction
    @stack('head')
</head>
<body class="flex min-h-screen flex-col text-slate-900 antialiased">
    @if (config('app.beta'))
        <x-beta-ribbon />
    @endif
    <x-announcement-banner />

    <header class="sticky top-0 z-30 border-b border-slate-900/5 bg-(--page-bg) sm:bg-(--page-bg)/80 sm:backdrop-blur-lg">
        <nav class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-x-4 px-4 py-3">
            <a href="{{ route('home') }}" class="group flex items-center gap-2.5">
                <img src="/favicon.png?v=6" alt="" class="size-8 transition group-hover:rotate-[-6deg]">
                <span class="font-display whitespace-nowrap text-lg font-bold text-slate-900">Viviliam Games</span>
            </a>
            {{-- Phones: the menu is a right-side panel. app.js toggles data-open on the menu and backdrop. --}}
            <button type="button" data-theme-toggle aria-label="Switch to dark mode" class="ml-auto flex size-11 cursor-pointer items-center justify-center rounded-full text-slate-600 hover:bg-slate-900/5 hover:text-slate-900 sm:order-last sm:ml-0">
                <svg class="theme-icon-moon size-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.72 9.72 0 0 1 18 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 0 0 3 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 0 0 9.002-5.998Z" /></svg>
                <svg class="theme-icon-sun size-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386-1.591 1.591M21 12h-2.25m-.386 6.364-1.591-1.591M12 18.75V21m-4.773-4.227-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0Z" /></svg>
            </button>
            <button type="button" data-menu-button aria-controls="site-menu" aria-expanded="false" aria-label="Menu" class="-mr-2 cursor-pointer rounded-lg p-2 text-slate-700 hover:bg-slate-900/5 sm:hidden">
                <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5"/></svg>
            </button>
            <div data-menu-backdrop class="fixed inset-0 z-40 hidden bg-slate-900/40 data-open:block sm:hidden"></div>
            <div id="site-menu" class="sm:ml-auto invisible fixed inset-y-0 right-0 z-50 flex w-72 max-w-[85%] translate-x-full flex-col gap-1 overflow-y-auto bg-white p-4 pt-16 text-sm font-medium shadow-2xl transition-[transform,visibility] duration-300 data-open:visible data-open:translate-x-0 sm:visible sm:static sm:z-auto sm:w-auto sm:max-w-none sm:translate-x-0 sm:flex-row sm:items-center sm:overflow-visible sm:bg-transparent sm:p-0 sm:shadow-none">
                <button type="button" data-menu-close aria-label="Close menu" class="absolute right-3 top-3 cursor-pointer rounded-lg p-2 text-slate-700 hover:bg-slate-900/5 sm:hidden">
                    <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
                <a href="{{ route('leaderboards.index') }}" @class(['nav-link', 'bg-slate-900/5 text-slate-900' => request()->routeIs('leaderboards.*')])>Leaderboards</a>
                @auth
                    @if (auth()->user()->isApproved())
                        @php
                            $unreadMessages = auth()->user()->messageReceipts()->whereNull('read_at')->whereHas('message')->count();
                        @endphp
                        <a href="{{ route('inbox.index') }}" @class(['nav-link', 'bg-slate-900/5 text-slate-900' => request()->routeIs('inbox.*')])>
                            Inbox
                            @if ($unreadMessages > 0)
                                <span class="ml-1 rounded-full bg-rose-600 px-1.5 py-0.5 text-xs font-bold text-white" aria-label="{{ $unreadMessages }} unread">{{ $unreadMessages }}</span>
                            @endif
                        </a>
                    @endif
                    <a href="{{ route('profile') }}" @class(['nav-link', 'bg-slate-900/5 text-slate-900' => request()->routeIs('profile')])>Profile</a>
                    @if (auth()->user()->isAdmin())
                        <a href="{{ url('/admin') }}" class="nav-link">Admin</a>
                    @endif
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="nav-link w-full cursor-pointer text-left">Log out</button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="nav-link">Log in</a>
                    <a href="{{ route('register') }}" class="btn btn-primary mt-1 px-4 py-1.5 sm:ml-1 sm:mt-0">Register</a>
                @endauth
            </div>
        </nav>
    </header>

    <main class="mx-auto w-full max-w-5xl flex-1 px-4 py-4 sm:py-10">
        @if (session('status'))
            <div class="notice mb-6 flex items-center gap-2 border-emerald-200 bg-emerald-50/90 text-emerald-800" role="status">
                <svg class="size-4 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-8 8a1 1 0 0 1-1.4 0l-4-4a1 1 0 1 1 1.4-1.4L8 12.6l7.3-7.3a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                <span>{{ \App\Support\StatusMessages::for(session('status')) }}</span>
            </div>
        @endif

        @yield('content')
    </main>

    <footer class="border-t border-slate-900/5">
        <div class="mx-auto flex max-w-5xl flex-col items-center justify-between gap-3 px-4 py-8 text-xs text-slate-500 sm:flex-row">
            <p>&copy; {{ now()->year }} Viviliam Games</p>
            <nav class="flex gap-5">
                <a href="{{ route('pages.rules') }}" class="transition hover:text-slate-900">Rules</a>
                <a href="{{ route('pages.privacy') }}" class="transition hover:text-slate-900">Privacy</a>
                <a href="{{ route('pages.terms') }}" class="transition hover:text-slate-900">Terms</a>
                <a href="{{ route('contact.create') }}" class="transition hover:text-slate-900">Contact</a>
            </nav>
        </div>
    </footer>

    @stack('scripts')
</body>
</html>
