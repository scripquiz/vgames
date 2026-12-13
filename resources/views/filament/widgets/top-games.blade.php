<x-filament-widgets::widget>
    <x-filament::section heading="Top games" description="Share of plays, last 30 days">
        <div class="flex flex-col gap-4">
            @forelse ($this->getGames() as $game)
                <div>
                    <div class="flex items-center justify-between gap-3 text-[13px] font-medium text-gray-950 dark:text-white">
                        <span class="truncate">{{ $game['name'] }}</span>
                        <span class="shrink-0 text-gray-500 dark:text-gray-400">
                            {{ number_format($game['plays']) }} plays · {{ $game['percentage'] }}%
                        </span>
                    </div>
                    <div class="mt-1.5 h-2 rounded-full bg-zinc-100 dark:bg-white/10">
                        <div class="h-2 rounded-full bg-amber-600" style="width: {{ $game['percentage'] }}%"></div>
                    </div>
                </div>
            @empty
                <p class="text-sm text-gray-500 dark:text-gray-400">No plays yet.</p>
            @endforelse
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
