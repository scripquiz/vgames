<x-filament-widgets::widget>
    <x-filament::section heading="Activity">
        @forelse ($this->getEntries() as $entry)
            <div class="flex items-start gap-3 py-2">
                <span class="mt-1.5 size-2 shrink-0 rounded-full bg-amber-600"></span>
                <div class="min-w-0 flex-1 text-sm">
                    <div class="text-gray-950 dark:text-white">{{ $entry->description }}</div>
                    <div class="text-xs text-gray-500 dark:text-gray-400">
                        {{ $entry->causer?->name ?? 'System' }} · {{ $entry->created_at->diffForHumans() }}
                    </div>
                </div>
            </div>
        @empty
            <p class="text-sm text-gray-500 dark:text-gray-400">No activity yet.</p>
        @endforelse
    </x-filament::section>
</x-filament-widgets::widget>
