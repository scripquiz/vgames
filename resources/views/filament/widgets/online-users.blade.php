@php($onlineUsers = $this->getOnlineUsers())
@php($guestCount = $this->getGuestCount())

<x-filament-widgets::widget>
    <x-filament::section class="[&_.fi-section-content]:!p-0">
        <x-slot name="heading">Online now: {{ number_format($onlineUsers->count()) }}</x-slot>
        <x-slot name="afterHeader">
            <span class="text-[13px] text-zinc-500 dark:text-zinc-400">
                Guests: {{ number_format($guestCount) }} · active in last {{ $this->getActiveMinutes() }} min
            </span>
        </x-slot>

        <div class="max-h-80 overflow-auto">
            <table class="w-full min-w-[320px] border-collapse text-left text-[13px]">
                <thead>
                    <tr class="bg-zinc-50 font-semibold text-zinc-600 dark:bg-white/5 dark:text-zinc-400">
                        <th class="px-5 py-2.5 font-semibold">Name</th>
                        <th class="px-5 py-2.5 font-semibold">Last active</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($onlineUsers as $online)
                        <tr class="border-t border-zinc-200 dark:border-zinc-800">
                            <td class="whitespace-nowrap px-5 py-3 font-medium text-gray-950 dark:text-white">
                                @php($displayName = $online['user']->leaderboard_name ?: $online['user']->full_name)
                                @if ($online['url'])
                                    <a href="{{ $online['url'] }}" class="hover:underline">{{ $displayName }}</a>
                                @else
                                    {{ $displayName }}
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-5 py-3 text-zinc-600 dark:text-zinc-400">{{ $online['lastActiveAt']->diffForHumans() }}</td>
                        </tr>
                    @empty
                        <tr class="border-t border-zinc-200 dark:border-zinc-800">
                            <td colspan="2" class="px-5 py-4 text-zinc-500">Nobody signed in right now.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
