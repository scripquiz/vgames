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
    </div>
@endsection
