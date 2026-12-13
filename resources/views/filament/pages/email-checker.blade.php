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
                $good = in_array($status, ['safe', 'valid'], true);
                $warn = in_array($status, ['catch_all', 'role_account', 'inbox_full', 'unknown'], true);
                $tone = $good ? 'green' : ($warn ? 'amber' : 'red');
                $toneClasses = [
                    'green' => 'border-green-200 bg-green-100 text-green-800',
                    'amber' => 'border-amber-200 bg-amber-100 text-amber-800',
                    'red' => 'border-red-200 bg-red-100 text-red-800',
                ];
                $boxClasses = [
                    'green' => 'border-green-200 bg-green-50 text-green-800',
                    'amber' => 'border-amber-200 bg-amber-50 text-amber-800',
                    'red' => 'border-red-200 bg-red-50 text-red-800',
                ];
                $neutral = 'border-zinc-200 bg-zinc-100 text-zinc-900';
                $badge = 'inline-flex min-h-6 items-center rounded-lg border px-2 text-xs font-semibold';
                $flag = fn ($value) => $value ? 'true' : 'false';
                // [field, true is good?]. Null means a neutral, informational flag.
                $leftFields = [
                    'is_safe_to_send' => true,
                    'is_valid_syntax' => true,
                    'is_role_account' => false,
                    'is_catch_all' => false,
                    'is_disposable' => false,
                    'is_forwarded' => false,
                    'is_free_email' => null,
                ];
                $rightFields = [
                    'can_connect_smtp' => true,
                    'mx_accepts_mail' => true,
                    'has_inbox_full' => false,
                    'is_disabled' => false,
                    'is_deliverable' => true,
                ];
                $flagClass = fn ($value, ?bool $goodWhenTrue) => $goodWhenTrue === null
                    ? $neutral
                    : (($value === $goodWhenTrue) ? $toneClasses['green'] : $toneClasses['red']);
            @endphp

            <div class="overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-[0_1px_2px_rgb(24_24_27/0.05),0_4px_12px_rgb(24_24_27/0.04)] dark:border-zinc-800 dark:bg-zinc-900">
                <div class="mx-6 flex flex-wrap items-center gap-4 border-b border-zinc-200 pt-6 pb-4 dark:border-zinc-800">
                    <div class="flex size-11 items-center justify-center rounded-xl bg-gradient-to-br from-green-500 to-green-600 shadow-lg shadow-green-500/30">
                        <x-filament::icon icon="heroicon-o-envelope" class="size-6 text-white" />
                    </div>
                    <div>
                        <h3 class="text-base font-semibold">Verification Result</h3>
                        <p class="text-sm font-medium text-blue-600">{{ $result['email'] ?? '' }}</p>
                    </div>
                    <div class="ms-auto flex gap-2">
                        <span class="inline-flex h-7 items-center rounded-lg border px-3 text-xs font-semibold uppercase {{ $toneClasses[$tone] }}">{{ str_replace('_', ' ', $status) }}</span>
                        @if (isset($result['overall_score']))
                            <span class="inline-flex h-7 items-center rounded-lg border border-zinc-200 bg-zinc-50 px-3 text-xs font-semibold text-zinc-600 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">Score: <b class="ms-1 text-zinc-950 dark:text-white">{{ $result['overall_score'] }}/100</b></span>
                        @endif
                    </div>
                </div>

                <div class="mx-6 mt-4 rounded-xl border px-4 py-3.5 text-center text-sm {{ $boxClasses[$tone] }}">
                    <strong class="block font-semibold">What does "{{ str_replace('_', ' ', $status) }}" mean?</strong>
                    {{ \App\Filament\Pages\EmailChecker::statusDescription($status) }}
                </div>

                <div class="grid grid-cols-1 gap-4 p-6 md:grid-cols-2">
                    <div class="rounded-xl border border-zinc-200 px-4 py-1 dark:border-zinc-800">
                        <div class="flex min-h-10 items-center justify-between border-b border-zinc-100 py-1.5 text-sm font-medium text-zinc-600 dark:border-zinc-800 dark:text-zinc-400">
                            status <span class="{{ $badge }} {{ $toneClasses[$tone] }}">{{ $status }}</span>
                        </div>
                        @if (isset($result['overall_score']))
                            <div class="flex min-h-10 items-center justify-between border-b border-zinc-100 py-1.5 text-sm font-medium text-zinc-600 dark:border-zinc-800 dark:text-zinc-400">
                                overall_score <span class="{{ $badge }} {{ $toneClasses[$tone] }}">{{ $result['overall_score'] }}/100</span>
                            </div>
                        @endif
                        @foreach ($leftFields as $field => $goodWhenTrue)
                            @continue(! array_key_exists($field, $result))
                            <div class="flex min-h-10 items-center justify-between border-b border-zinc-100 py-1.5 text-sm font-medium text-zinc-600 last:border-0 dark:border-zinc-800 dark:text-zinc-400">
                                {{ $field }} <span class="{{ $badge }} {{ $flagClass((bool) $result[$field], $goodWhenTrue) }}">{{ $flag($result[$field]) }}</span>
                            </div>
                        @endforeach
                    </div>

                    <div class="rounded-xl border border-zinc-200 px-4 py-1 dark:border-zinc-800">
                        @foreach (['can_connect_smtp', 'mx_accepts_mail'] as $field)
                            @continue(! array_key_exists($field, $result))
                            <div class="flex min-h-10 items-center justify-between border-b border-zinc-100 py-1.5 text-sm font-medium text-zinc-600 dark:border-zinc-800 dark:text-zinc-400">
                                {{ $field }} <span class="{{ $badge }} {{ $flagClass((bool) $result[$field], true) }}">{{ $flag($result[$field]) }}</span>
                            </div>
                        @endforeach
                        @if (! empty($result['mx_records']))
                            <div class="border-b border-zinc-100 py-2.5 text-sm font-medium text-zinc-600 dark:border-zinc-800 dark:text-zinc-400">
                                mx_records
                                @foreach ((array) $result['mx_records'] as $record)
                                    <code class="mt-1.5 block rounded-full border border-zinc-200 bg-zinc-50 px-3 py-1 text-center text-xs text-zinc-700 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">{{ $record }}</code>
                                @endforeach
                            </div>
                        @endif
                        @foreach (['has_inbox_full', 'is_disabled', 'is_deliverable'] as $field)
                            @continue(! array_key_exists($field, $result))
                            <div class="flex min-h-10 items-center justify-between border-b border-zinc-100 py-1.5 text-sm font-medium text-zinc-600 last:border-0 dark:border-zinc-800 dark:text-zinc-400">
                                {{ $field }} <span class="{{ $badge }} {{ $flagClass((bool) $result[$field], $rightFields[$field]) }}">{{ $flag($result[$field]) }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>

                <p class="px-6 pb-4 text-xs text-zinc-500">Mode: {{ $result['verification_mode'] ?? '—' }}</p>
            </div>
        @endif
    @endunless
</x-filament-panels::page>
