<x-filament-panels::page>
    @unless ($this->isConfigured())
        <x-filament::section>
            <x-slot name="heading">Reoon API key missing</x-slot>
            Add <code>REOON_API_KEY=your-key</code> to the <code>.env</code> file, then reload this page.
        </x-filament::section>
    @else
        <x-filament::section>
            <x-slot name="heading">Credits</x-slot>
            <x-slot name="afterHeader">
                <x-filament::button size="xs" color="gray" wire:click="refreshBalance">Refresh</x-filament::button>
            </x-slot>

            @if ($balance)
                <dl class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div>
                        <dt class="text-sm text-gray-500 dark:text-gray-400">Daily credits left</dt>
                        <dd class="text-2xl font-semibold">{{ number_format((int) ($balance['remaining_daily_credits'] ?? 0)) }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm text-gray-500 dark:text-gray-400">Instant credits left</dt>
                        <dd class="text-2xl font-semibold">{{ number_format((int) ($balance['remaining_instant_credits'] ?? 0)) }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm text-gray-500 dark:text-gray-400">API key</dt>
                        <dd class="text-2xl font-semibold">{{ ucfirst((string) ($balance['api_status'] ?? 'unknown')) }}</dd>
                    </div>
                </dl>
            @else
                <p class="text-sm text-danger-600 dark:text-danger-400">{{ $balanceError ?? 'Balance not loaded.' }}</p>
            @endif
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Check an email</x-slot>

            <form wire:submit="check" class="space-y-4">
                {{ $this->form }}

                <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="check">
                    <span wire:loading.remove wire:target="check">Check email</span>
                    <span wire:loading wire:target="check">Checking…</span>
                </x-filament::button>
            </form>
        </x-filament::section>

        @if ($errorMessage)
            <x-filament::section>
                <p class="text-danger-600 dark:text-danger-400">{{ $errorMessage }}</p>
            </x-filament::section>
        @endif

        @if ($result)
            @php
                $status = (string) ($result['status'] ?? 'unknown');
                $color = match ($status) {
                    'valid', 'safe' => 'success',
                    'catch_all', 'role_account', 'inbox_full', 'unknown' => 'warning',
                    default => 'danger',
                };
                $flag = fn ($value) => $value === true ? 'Yes' : ($value === false ? 'No' : '—');
                $rows = [
                    'Valid syntax' => $result['is_valid_syntax'] ?? null,
                    'Mail server accepts mail' => $result['mx_accepts_mail'] ?? null,
                    'Disposable address' => $result['is_disposable'] ?? null,
                    'Role account (info@, admin@…)' => $result['is_role_account'] ?? null,
                    'Free provider (Gmail, Yahoo…)' => $result['is_free_email'] ?? null,
                    'Safe to send' => $result['is_safe_to_send'] ?? null,
                    'Deliverable' => $result['is_deliverable'] ?? null,
                    'Catch-all domain' => $result['is_catch_all'] ?? null,
                    'Inbox full' => $result['has_inbox_full'] ?? null,
                    'Inbox disabled' => $result['is_disabled'] ?? null,
                ];
            @endphp

            <x-filament::section>
                <x-slot name="heading">{{ $result['email'] ?? 'Result' }}</x-slot>
                <x-slot name="afterHeader">
                    <x-filament::badge :color="$color" size="lg">{{ str_replace('_', ' ', $status) }}</x-filament::badge>
                </x-slot>

                @if (isset($result['overall_score']))
                    <p class="mb-4 text-sm text-gray-500 dark:text-gray-400">Score: <strong>{{ $result['overall_score'] }}</strong> / 100</p>
                @endif

                <dl class="grid grid-cols-1 gap-x-8 gap-y-2 sm:grid-cols-2">
                    @foreach ($rows as $label => $value)
                        @continue($value === null)
                        <div class="flex justify-between border-b border-gray-100 py-1 dark:border-white/10">
                            <dt class="text-sm text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                            <dd class="text-sm font-medium">{{ $flag($value) }}</dd>
                        </div>
                    @endforeach
                </dl>

                @if (! empty($result['mx_records']))
                    <p class="mt-4 text-xs text-gray-500 dark:text-gray-400">Mail servers: {{ implode(', ', (array) $result['mx_records']) }}</p>
                @endif

                <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">Mode: {{ $result['verification_mode'] ?? '—' }}</p>
            </x-filament::section>
        @endif
    @endunless
</x-filament-panels::page>
