<x-filament-widgets::widget>
    <x-filament::section class="[&_.fi-section-content]:!p-0">
        <x-slot name="heading">Received messages</x-slot>
        <x-slot name="afterHeader">
            <a href="{{ $this->getViewAllUrl() }}" class="text-[13px] font-medium text-amber-700 hover:underline dark:text-amber-400">View all</a>
        </x-slot>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[420px] border-collapse text-left text-[13px]">
                <thead>
                    <tr class="bg-zinc-50 font-semibold text-zinc-600 dark:bg-white/5 dark:text-zinc-400">
                        <th class="px-5 py-2.5 font-semibold">From</th>
                        <th class="px-3 py-2.5 font-semibold">Message</th>
                        <th class="px-3 py-2.5 font-semibold">Status</th>
                        <th class="px-5 py-2.5 font-semibold">When</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->getFeedback() as $feedback)
                        <tr class="border-t border-zinc-200 dark:border-zinc-800">
                            <td class="whitespace-nowrap px-5 py-3 font-medium text-gray-950 dark:text-white">
                                {{ $feedback->senderName() }}
                            </td>
                            <td class="px-3 py-3 text-zinc-600 dark:text-zinc-400">
                                <span class="mr-1 text-xs font-semibold uppercase text-zinc-400">{{ $feedback->categoryLabel() }}</span>
                                {{ \Illuminate\Support\Str::limit($feedback->subject ?? $feedback->message, 60) }}
                            </td>
                            <td class="px-3 py-3">
                                @if ($feedback->read_at)
                                    <span class="inline-block rounded-full bg-green-100 px-2.5 py-0.5 text-xs font-semibold text-green-800 dark:bg-green-950 dark:text-green-400">Read</span>
                                @else
                                    <span class="inline-block rounded-full bg-blue-100 px-2.5 py-0.5 text-xs font-semibold text-blue-800 dark:bg-blue-950 dark:text-blue-300">New</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-5 py-3 text-zinc-600 dark:text-zinc-400">{{ $feedback->created_at->diffForHumans() }}</td>
                        </tr>
                    @empty
                        <tr class="border-t border-zinc-200 dark:border-zinc-800">
                            <td colspan="4" class="px-5 py-4 text-zinc-500">No messages yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
