@extends('layouts.app', ['title' => 'Register'])

@section('content')
    <x-auth-card title="Create your account">
        <form method="POST" action="{{ route('register.store') }}" class="space-y-4">
            @csrf
            <x-field name="full_name" label="Full name" autocomplete="name" required autofocus />
            <x-field name="email" label="Email" type="email" autocomplete="email" required />
            <x-field name="email_confirmation" label="Confirm email" type="email" autocomplete="off" required
                hint="Type it again to make sure there are no typos." />

            <div>
                <label for="country" class="block text-sm font-medium text-slate-700">Country</label>
                <select id="country" name="country" required
                    class="input {{ $errors->has('country') ? 'border-red-400 focus:border-red-500 focus:ring-red-500/15' : 'border-slate-300' }}">
                    @foreach ($countries as $code => $name)
                        <option value="{{ $code }}" @selected(old('country', 'IN') === $code)>{{ $name }}</option>
                    @endforeach
                </select>
                @error('country')
                    <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <x-field name="mobile" label="Mobile number" type="tel" autocomplete="tel-national"
                hint="Without the country code, e.g. 98765 43210." />
            <x-field name="password" label="Password" type="password" autocomplete="new-password" required />
            <x-field name="password_confirmation" label="Confirm password" type="password" autocomplete="new-password" required />

            <div><x-whatsapp-join /></div>

            <div>
                <label class="flex items-start gap-2.5 text-sm text-slate-700">
                    <input type="checkbox" name="privacy" value="1" required class="checkbox mt-0.5" @checked(old('privacy'))>
                    <span>I accept the privacy policy and terms.</span>
                </label>
                @error('privacy')
                    <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            @include('partials.turnstile')

            <x-button>Register</x-button>
        </form>

        <p class="notice mt-6 border-slate-200 bg-slate-50 text-slate-600">
            New accounts will be reviewed and approved by our team. Once approved you can appear on the leaderboard.
        </p>
        <p class="mt-5 text-center text-sm text-slate-600">
            Already registered? <a href="{{ route('login') }}" class="link">Log in</a>
        </p>
    </x-auth-card>
@endsection
