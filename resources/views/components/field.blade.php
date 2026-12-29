@props(['name', 'label', 'type' => 'text', 'value' => null, 'bag' => 'default', 'hint' => null, 'id' => null])
@php($error = $errors->getBag($bag)->first($name))
@php($id ??= $name)
@php($isPassword = $type === 'password')
<div>
    <label for="{{ $id }}" class="block text-sm font-medium text-slate-700">{{ $label }}</label>
    @if ($isPassword)
        <div class="relative">
    @endif
    <input
        id="{{ $id }}"
        name="{{ $name }}"
        type="{{ $type }}"
        @if (! $isPassword) value="{{ old($name, $value) }}" @endif
        {{ $attributes->merge(['class' => 'input '.($isPassword ? 'pr-12 ' : '').($error ? 'border-red-400 focus:border-red-500 focus:ring-red-500/15' : 'border-slate-300')]) }}
    >
    @if ($isPassword)
            <button
                type="button"
                class="password-toggle absolute inset-y-0 right-0 mt-1.5 flex w-11 items-center justify-center rounded-r-xl text-slate-400 hover:text-slate-600 focus:outline-none focus-visible:text-slate-700"
                data-password-toggle="{{ $id }}"
                aria-controls="{{ $id }}"
                aria-label="Show password"
                aria-pressed="false"
            >
                <svg data-eye-open xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-5" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                </svg>
                <svg data-eye-closed xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="hidden size-5" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88" />
                </svg>
            </button>
        </div>
        @once
            @push('scripts')
                <script>
                    document.addEventListener('click', (event) => {
                        const button = event.target.closest('[data-password-toggle]');
                        if (! button) {
                            return;
                        }
                        const input = document.getElementById(button.dataset.passwordToggle);
                        if (! input) {
                            return;
                        }
                        const show = input.type === 'password';
                        input.type = show ? 'text' : 'password';
                        input.classList.toggle('is-revealed', show);
                        button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
                        button.setAttribute('aria-pressed', show ? 'true' : 'false');
                        button.querySelector('[data-eye-open]').classList.toggle('hidden', show);
                        button.querySelector('[data-eye-closed]').classList.toggle('hidden', ! show);
                    });
                    document.addEventListener('submit', (event) => {
                        event.target.querySelectorAll('input.is-revealed').forEach((input) => {
                            input.type = 'password';
                            input.classList.remove('is-revealed');
                        });
                    });
                </script>
            @endpush
        @endonce
    @endif
    @if ($hint)
        <p class="mt-1.5 text-xs text-slate-500">{{ $hint }}</p>
    @endif
    @if ($error)
        <p class="mt-1.5 text-sm text-red-600">{{ $error }}</p>
    @endif
</div>
