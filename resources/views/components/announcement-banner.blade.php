{{-- Live announcement for this viewer. app.js hides a closable one that was already closed (localStorage). --}}
@php
    $announcement = \App\Models\Announcement::forViewer(auth()->user())->first();
@endphp

@if ($announcement)
    @php
        $colors = [
            'info' => 'border-sky-200 bg-sky-50 text-sky-950',
            'warning' => 'border-amber-300 bg-amber-100 text-amber-950',
            'success' => 'border-emerald-200 bg-emerald-50 text-emerald-950',
        ][$announcement->style] ?? 'border-sky-200 bg-sky-50 text-sky-950';
    @endphp
    <div role="status" data-announcement data-key="{{ $announcement->dismissKey() }}" @class(['border-b', $colors])>
        <div class="mx-auto flex max-w-5xl items-start gap-3 px-4 py-3 text-sm leading-relaxed sm:text-base">
            <p class="flex-1">
                @if ($announcement->title)
                    <strong class="font-semibold">{{ $announcement->title }}</strong>
                @endif
                {{ $announcement->message }}
                @if ($announcement->link_url && $announcement->link_label)
                    <a href="{{ $announcement->link_url }}" target="_blank" rel="noopener noreferrer" class="font-semibold underline underline-offset-2">{{ $announcement->link_label }}</a>
                @endif
            </p>
            @if ($announcement->dismissible)
                <button type="button" data-announcement-close aria-label="Close announcement" class="-m-1 cursor-pointer rounded-full p-1 hover:bg-black/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-current">
                    <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                </button>
            @endif
        </div>
    </div>
@endif
