@extends('layouts.app', ['title' => 'Your profile'])

@section('content')
    @php($status = $user->status)

    <div class="mx-auto max-w-2xl space-y-6">
        <section class="card p-6 sm:p-8">
            <p class="eyebrow">Your profile</p>
            <h1 class="mt-2 text-3xl font-extrabold text-slate-900">Hi, {{ $user->full_name }}</h1>

            @if ($status === \App\Enums\UserStatus::Approved)
                <p class="notice mt-5 border-emerald-200 bg-emerald-50/80 text-emerald-900">
                    Your account is approved. Your leaderboard name is
                    <strong>{{ $user->leaderboard_name }}</strong>.
                </p>
            @else
                <p class="notice mt-5 border-amber-200 bg-amber-50/80 text-amber-900">
                    Your account is waiting for approval. We'll email you once our team has reviewed it.
                </p>
            @endif

            <dl class="mt-6 grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                <div class="rounded-xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100">
                    <dt class="text-xs font-medium uppercase tracking-wider text-slate-500">Mobile</dt>
                    <dd class="mt-1 font-medium text-slate-900">{{ $user->mobile_e164 }}</dd>
                </div>
                <div class="rounded-xl bg-slate-50 px-4 py-3 ring-1 ring-slate-100">
                    <dt class="text-xs font-medium uppercase tracking-wider text-slate-500">Country</dt>
                    <dd class="mt-1 font-medium text-slate-900">{{ \App\Support\Countries::name($user->country_code) }}</dd>
                </div>
            </dl>
            <p class="mt-3 text-xs text-slate-500">To change your mobile number or leaderboard name, contact support.</p>
        </section>

        <section class="card p-6 sm:p-8">
            <h2 class="mb-5 text-xl font-bold text-slate-900">Your stats</h2>
            <dl class="grid grid-cols-2 gap-3 text-center sm:grid-cols-5">
                @foreach ([
                    'Rounds ranked' => $stats['rounds'],
                    'Wins' => $stats['wins'],
                    'Points' => $stats['points'],
                    'Current streak' => $streaks['current'],
                    'Best streak' => $streaks['best'],
                ] as $label => $value)
                    <div class="flex flex-col-reverse rounded-xl bg-gradient-to-b from-white to-slate-50 px-2 py-4 ring-1 ring-slate-200/70">
                        <dt class="mt-1 text-xs text-slate-500">{{ $label }}</dt>
                        <dd class="font-display text-3xl font-bold tabular-nums text-indigo-700">{{ number_format($value) }}</dd>
                    </div>
                @endforeach
            </dl>
            <p class="mt-3 text-xs text-slate-500">A streak counts the days in a row you played at least one round.</p>

            @if ($bests !== [])
                <h3 class="mb-2 mt-8 text-lg font-bold text-slate-900">Personal bests</h3>
                <ul class="divide-y divide-slate-100 text-sm">
                    @foreach ($bests as $best)
                        <li class="flex items-center justify-between gap-4 py-2.5">
                            <a href="{{ route('games.show', $best['slug']) }}" class="font-medium text-slate-800 transition hover:text-indigo-700">{{ $best['game'] }}</a>
                            <span class="text-right">
                                <strong class="font-mono tabular-nums text-slate-900">{{ number_format($best['score']) }}</strong>
                                <span class="text-slate-500">· {{ \App\Support\Format::duration($best['duration_ms']) }} · {{ \Carbon\CarbonImmutable::parse($best['play_date'])->format('j M Y') }}</span>
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="card overflow-hidden">
            <h2 class="px-6 pt-6 text-xl font-bold text-slate-900 sm:px-8 sm:pt-8">Recent results</h2>
            @if ($history->isEmpty())
                <p class="px-6 pb-6 pt-4 text-sm text-slate-500 sm:px-8 sm:pb-8">
                    @if ($status === \App\Enums\UserStatus::Approved)
                        No finished rounds yet. Your results appear here once a round you played ends.
                    @else
                        Results appear here once your account is approved and a round you played ends.
                    @endif
                </p>
            @else
                <div class="mt-4 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="table-head border-y border-slate-100 bg-slate-50/70">
                            <tr>
                                <th class="px-6 py-3 sm:pl-8">Date</th>
                                <th class="px-2 py-3">Game</th>
                                <th class="px-2 py-3 text-right">Rank</th>
                                <th class="px-2 py-3 text-right">Score</th>
                                <th class="px-6 py-3 text-right sm:pr-8">Points</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($history as $row)
                                <tr class="transition hover:bg-slate-50/70">
                                    <td class="whitespace-nowrap px-6 py-3 text-slate-500 sm:pl-8">{{ \Carbon\CarbonImmutable::parse($row->play_date)->format('j M') }}</td>
                                    <td class="px-2 py-3"><a href="{{ route('games.show', $row->game_slug) }}" class="font-medium text-slate-800 transition hover:text-indigo-700">{{ $row->game_name }}</a></td>
                                    <td class="px-2 py-3 text-right tabular-nums text-slate-600">#{{ $row->rank }}</td>
                                    <td class="px-2 py-3 text-right font-mono font-semibold tabular-nums text-slate-900">{{ number_format($row->score) }}</td>
                                    <td class="px-6 py-3 text-right tabular-nums text-slate-600 sm:pr-8">{{ number_format($row->overall_points) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section class="card p-6 sm:p-8">
            <h2 class="mb-5 text-xl font-bold text-slate-900">Profile details</h2>
            <form method="POST" action="{{ route('user-profile-information.update') }}" class="space-y-4">
                @csrf
                @method('PUT')
                <x-field name="full_name" label="Full name" :value="$user->full_name" bag="updateProfileInformation" autocomplete="name" required />
                <x-field name="email" label="Email" type="email" :value="$user->email" bag="updateProfileInformation" autocomplete="email" required
                    hint="If you change your email you will need to verify the new address." />

                <label class="flex items-start gap-2.5 text-sm text-slate-700">
                    <input type="hidden" name="whatsapp_opt_in" value="0">
                    <input type="checkbox" name="whatsapp_opt_in" value="1" class="checkbox mt-0.5"
                        @checked(old('whatsapp_opt_in', $user->whatsapp_opt_in))>
                    <span>Send me game reminders and results on WhatsApp.</span>
                </label>

                <div class="pt-1 sm:w-48"><x-button>Save</x-button></div>
            </form>
        </section>

        <section class="card p-6 sm:p-8">
            <h2 class="mb-5 text-xl font-bold text-slate-900">Change password</h2>
            <form method="POST" action="{{ route('user-password.update') }}" class="space-y-4">
                @csrf
                @method('PUT')
                <x-field name="current_password" label="Current password" type="password" bag="updatePassword" autocomplete="current-password" required />
                <x-field name="password" label="New password" type="password" bag="updatePassword" autocomplete="new-password" required />
                <x-field name="password_confirmation" label="Confirm new password" type="password" bag="updatePassword" autocomplete="new-password" required />

                <div class="pt-1 sm:w-48"><x-button>Update password</x-button></div>
            </form>
        </section>

        <section class="card border-red-200 p-6 sm:p-8">
            <h2 class="mb-2 text-xl font-bold text-red-700">Delete account</h2>
            <p class="mb-5 text-sm leading-relaxed text-slate-600">Your account is closed and your name is removed from all leaderboards. This can't be undone from the site.</p>
            <form method="POST" action="{{ route('profile.destroy') }}" class="space-y-4"
                onsubmit="return confirm('Delete your account? This cannot be undone.')">
                @csrf
                @method('DELETE')
                <x-field name="current_password" id="delete_current_password" label="Confirm with your password" type="password" bag="deleteAccount" autocomplete="current-password" required />
                <div class="pt-1 sm:w-48"><x-button variant="danger">Delete my account</x-button></div>
            </form>
        </section>
    </div>
@endsection
