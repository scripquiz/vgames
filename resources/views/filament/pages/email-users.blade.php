@php
    $count = $this->recipientCount();
    $skipped = $this->skippedCount();
    $firstName = $this->previewFirstName();
    $subject = str_replace('{name}', $firstName, (string) ($data['subject'] ?? ''));
    $body = str_replace('{name}', $firstName, (string) ($data['body'] ?? ''));
@endphp

<x-filament-panels::page>
    <p class="text-sm text-gray-500 dark:text-gray-400">Send an email to players. Emails are queued and sent in batches. Service messages only, not marketing.</p>

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-5">
        <div class="space-y-6 xl:col-span-3">
            <x-filament::section>
                <x-slot name="heading">Compose</x-slot>

                {{ $this->form }}

                <div class="mt-4 flex flex-wrap items-center gap-2 text-sm">
                    <span class="rounded-full bg-amber-100 px-3 py-1 font-medium text-amber-800">
                        Will be sent to {{ number_format($count) }} {{ \Illuminate\Support\Str::plural('recipient', $count) }}
                    </span>
                    @if ($skipped > 0)
                        <span class="rounded-full bg-gray-100 px-3 py-1 text-gray-600">{{ $skipped }} skipped (no verified email)</span>
                    @endif
                </div>

                <div class="mt-4 flex flex-wrap gap-2">
                    <x-filament::button color="gray" wire:click="sendTest" wire:loading.attr="disabled" wire:target="sendTest">
                        Send test to me
                    </x-filament::button>
                    <x-filament::button
                        wire:click="send"
                        wire:confirm="Send to {{ $count }} {{ \Illuminate\Support\Str::plural('user', $count) }}? This cannot be undone."
                        wire:loading.attr="disabled"
                        wire:target="send"
                        :disabled="$count === 0"
                    >
                        Send to {{ $count }} {{ \Illuminate\Support\Str::plural('user', $count) }}…
                    </x-filament::button>
                </div>
            </x-filament::section>
        </div>

        <div class="xl:col-span-2">
            <x-filament::section>
                <x-slot name="heading">Preview</x-slot>

                <dl class="mb-3 space-y-1 text-sm">
                    <div><dt class="inline text-gray-500">From:</dt> <dd class="inline">{{ config('mail.from.name') }} &lt;{{ config('mail.from.address') }}&gt;</dd></div>
                    <div><dt class="inline text-gray-500">Subject:</dt> <dd class="inline font-medium">{{ $subject !== '' ? $subject : '—' }}</dd></div>
                </dl>

                <div class="rounded-xl border border-gray-200 bg-white p-5 text-sm text-gray-800">
                    <p class="mb-3 text-base font-semibold">Hi {{ $firstName }},</p>
                    <div class="whitespace-pre-line">{{ $body !== '' ? $body : 'Your message appears here.' }}</div>
                    @if (filled($data['button_label'] ?? null) && filled($data['button_url'] ?? null))
                        <span class="mt-4 inline-block rounded-lg bg-amber-600 px-4 py-2 font-medium text-white">{{ $data['button_label'] }}</span>
                    @endif
                    <p class="mt-5 border-t border-gray-200 pt-3 text-xs text-gray-500">You are receiving this service message because you have an account at {{ config('app.name') }}.</p>
                </div>
            </x-filament::section>
        </div>
    </div>

    <x-filament::section>
        <x-slot name="heading">Sent emails</x-slot>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="text-gray-500">
                    <tr>
                        <th class="py-2 pr-4 font-medium">Subject</th>
                        <th class="py-2 pr-4 font-medium">Audience</th>
                        <th class="py-2 pr-4 font-medium">Sent by</th>
                        <th class="py-2 pr-4 font-medium">Date</th>
                        <th class="py-2 pr-4 font-medium">Progress</th>
                        <th class="py-2 font-medium">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->history() as $item)
                        @php
                            $done = $item->sent_total + $item->failed_total;
                            $status = $done < $item->recipient_count ? 'Sending' : ($item->failed_total > 0 ? $item->failed_total.' failed' : 'Sent');
                        @endphp
                        <tr class="border-t border-gray-100">
                            <td class="py-2 pr-4 font-medium">{{ $item->subject }}</td>
                            <td class="py-2 pr-4">{{ $item->audience_label }}</td>
                            <td class="py-2 pr-4">{{ $item->creator?->full_name ?? '—' }}</td>
                            <td class="py-2 pr-4">{{ $item->created_at->timezone(config('vgames.site_timezone'))->format('d M Y, H:i').' IST' }}</td>
                            <td class="py-2 pr-4">{{ $item->sent_total }}/{{ $item->recipient_count }}</td>
                            <td class="py-2">{{ $status }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-4 text-gray-500">No emails sent yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
