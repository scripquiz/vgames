@if (filled(config('vgames.turnstile.site_key')))
    <div class="cf-turnstile" data-sitekey="{{ config('vgames.turnstile.site_key') }}"></div>
    @error('cf-turnstile-response')
        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
    @enderror
    @once
        @push('scripts')
            <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
        @endpush
    @endonce
@endif
