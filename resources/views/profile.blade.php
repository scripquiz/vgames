@extends('layouts.app', ['title' => 'Your profile'])

@section('content')
    @php($status = $user->status)

    <div class="mx-auto max-w-2xl space-y-8">
        <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
            <h1 class="text-2xl font-bold tracking-tight">Hi, {{ $user->full_name }}</h1>

            @if ($status === \App\Enums\UserStatus::Approved)
                <p class="mt-3 rounded-md bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                    Your account is approved. Your leaderboard name is
                    <strong>{{ $user->leaderboard_name }}</strong>.
                </p>
            @else
                <p class="mt-3 rounded-md bg-amber-50 px-4 py-3 text-sm text-amber-800">
                    Your account is waiting for approval. We'll email you once our team has reviewed it.
                </p>
            @endif

            <dl class="mt-4 grid grid-cols-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                <div><dt class="text-slate-500">Mobile</dt><dd>{{ $user->mobile_e164 }}</dd></div>
                <div><dt class="text-slate-500">Country</dt><dd>{{ \App\Support\Countries::name($user->country_code) }}</dd></div>
            </dl>
            <p class="mt-2 text-xs text-slate-500">To change your mobile number or leaderboard name, contact support.</p>
        </section>

        <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="mb-4 text-lg font-semibold">Your stats</h2>
            <dl class="grid grid-cols-2 gap-3 text-center sm:grid-cols-5">
                @foreach ([
                    'Rounds ranked' => $stats['rounds'],
                    'Wins' => $stats['wins'],
                    'Points' => $stats['points'],
                    'Current streak' => $streaks['current'],
                    'Best streak' => $streaks['best'],
                ] as $label => $value)
                    <div class="rounded-md bg-slate-50 px-2 py-3">
                        <dd class="text-2xl font-bold text-indigo-700">{{ number_format($value) }}</dd>
                        <dt class="text-xs text-slate-500">{{ $label }}</dt>
                    </div>
                @endforeach
            </dl>
            <p class="mt-3 text-xs text-slate-500">A streak counts the days in a row you played at least one round.</p>

            @if ($bests !== [])
                <h3 class="mb-2 mt-6 font-semibold">Personal bests</h3>
                <ul class="divide-y divide-slate-100 text-sm">
                    @foreach ($bests as $best)
                        <li class="flex items-center justify-between gap-4 py-2">
                            <a href="{{ route('games.show', $best['slug']) }}" class="font-medium hover:text-indigo-700">{{ $best['game'] }}</a>
                            <span class="text-right">
                                <strong>{{ number_format($best['score']) }}</strong>
                                <span class="text-slate-500">· {{ \App\Support\Format::duration($best['duration_ms']) }} · {{ \Carbon\CarbonImmutable::parse($best['play_date'])->format('j M Y') }}</span>
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="mb-4 text-lg font-semibold">Recent results</h2>
            @if ($history->isEmpty())
                <p class="text-sm text-slate-500">
                    @if ($status === \App\Enums\UserStatus::Approved)
                        No finished rounds yet. Your results appear here once a round you played ends.
                    @else
                        Results appear here once your account is approved and a round you played ends.
                    @endif
                </p>
            @else
                <div class="-mx-6 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="text-xs uppercase text-slate-500">
                            <tr>
                                <th class="px-6 py-2 font-medium">Date</th>
                                <th class="px-2 py-2 font-medium">Game</th>
                                <th class="px-2 py-2 text-right font-medium">Rank</th>
                                <th class="px-2 py-2 text-right font-medium">Score</th>
                                <th class="px-6 py-2 text-right font-medium">Points</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($history as $row)
                                <tr>
                                    <td class="whitespace-nowrap px-6 py-2">{{ \Carbon\CarbonImmutable::parse($row->play_date)->format('j M') }}</td>
                                    <td class="px-2 py-2"><a href="{{ route('games.show', $row->game_slug) }}" class="hover:text-indigo-700">{{ $row->game_name }}</a></td>
                                    <td class="px-2 py-2 text-right">#{{ $row->rank }}</td>
                                    <td class="px-2 py-2 text-right">{{ number_format($row->score) }}</td>
                                    <td class="px-6 py-2 text-right">{{ number_format($row->overall_points) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="mb-4 text-lg font-semibold">Profile details</h2>
            <form method="POST" action="{{ route('user-profile-information.update') }}" class="space-y-4">
                @csrf
                @method('PUT')
                <x-field name="full_name" label="Full name" :value="$user->full_name" bag="updateProfileInformation" autocomplete="name" required />
                <x-field name="email" label="Email" type="email" :value="$user->email" bag="updateProfileInformation" autocomplete="email" required
                    hint="If you change your email you will need to verify the new address." />

                <label class="flex items-start gap-2 text-sm">
                    <input type="hidden" name="whatsapp_opt_in" value="0">
                    <input type="checkbox" name="whatsapp_opt_in" value="1" class="mt-0.5 rounded border-slate-300"
                        @checked(old('whatsapp_opt_in', $user->whatsapp_opt_in))>
                    <span>Send me game reminders and results on WhatsApp.</span>
                </label>

                <div class="sm:w-48"><x-button>Save</x-button></div>
            </form>
        </section>

        <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="mb-4 text-lg font-semibold">Change password</h2>
            <form method="POST" action="{{ route('user-password.update') }}" class="space-y-4">
                @csrf
                @method('PUT')
                <x-field name="current_password" label="Current password" type="password" bag="updatePassword" autocomplete="current-password" required />
                <x-field name="password" label="New password" type="password" bag="updatePassword" autocomplete="new-password" required />
                <x-field name="password_confirmation" label="Confirm new password" type="password" bag="updatePassword" autocomplete="new-password" required />

                <div class="sm:w-48"><x-button>Update password</x-button></div>
            </form>
        </section>

        <section class="rounded-lg border border-red-200 bg-white p-6 shadow-sm">
            <h2 class="mb-2 text-lg font-semibold text-red-700">Delete account</h2>
            <p class="mb-4 text-sm text-slate-600">Your account is closed and your name is removed from all leaderboards. This can't be undone from the site.</p>
            <form method="POST" action="{{ route('profile.destroy') }}" class="space-y-4"
                onsubmit="return confirm('Delete your account? This cannot be undone.')">
                @csrf
                @method('DELETE')
                <x-field name="current_password" id="delete_current_password" label="Confirm with your password" type="password" bag="deleteAccount" autocomplete="current-password" required />
                <div class="sm:w-48"><x-button variant="danger">Delete my account</x-button></div>
            </form>
        </section>
    </div>
@endsection
