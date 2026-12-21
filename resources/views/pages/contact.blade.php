@extends('layouts.app', ['title' => 'Contact'])

@section('content')
    <x-auth-card title="Contact us">
        <form method="POST" action="{{ route('contact.store') }}" class="space-y-4">
            @csrf

            @guest
                <x-field name="name" label="Your name" required maxlength="120" autocomplete="name" />
                <x-field name="email" label="Email" type="email" required maxlength="255" autocomplete="email" hint="We use this only to reply to you." />
            @endguest

            <x-field name="subject" label="Subject" required maxlength="120" />

            <div>
                <label for="contact-message" class="block text-sm font-medium text-slate-700">Message</label>
                <textarea
                    id="contact-message"
                    name="message"
                    rows="6"
                    required
                    minlength="3"
                    maxlength="2000"
                    class="input {{ $errors->has('message') ? 'border-red-400 focus:border-red-500 focus:ring-red-500/15' : 'border-slate-300' }}"
                >{{ old('message') }}</textarea>
                @error('message')
                    <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="hidden" aria-hidden="true">
                <label for="leave_blank">Leave this blank</label>
                <input id="leave_blank" name="leave_blank" type="text" tabindex="-1" autocomplete="off">
            </div>

            <x-button>Send message</x-button>
        </form>
    </x-auth-card>
@endsection
