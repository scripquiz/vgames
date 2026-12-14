{{-- Live announcement for this viewer. app.js hides a closable one that was already closed (localStorage). --}}
@php
    $announcement = \App\Models\Announcement::forViewer(auth()->user())->first();
@endphp

@if ($announcement && $announcement->isHero())
    @php
        $heroColors = [
            'info' => 'bg-sky-900 text-white',
            'warning' => 'bg-amber-600 text-white',
            'success' => 'bg-emerald-800 text-white',
        ][$announcement->style] ?? 'bg-sky-900 text-white';
        $heroImage = $announcement->image ? \Illuminate\Support\Facades\Storage::disk('public')->url($announcement->image) : null;
        $heroMobile = $announcement->mobile_image ? \Illuminate\Support\Facades\Storage::disk('public')->url($announcement->mobile_image) : null;
        $heroAlt = trim(($announcement->title ? $announcement->title.'. ' : '').$announcement->message);
    @endphp
    <div role="status" data-announcement data-announcement-hero data-key="{{ $announcement->dismissKey() }}" class="relative mx-auto w-full max-w-6xl px-4 pt-3">
        <div @class(['relative overflow-hidden rounded-2xl', $heroColors => ! $heroImage])>
            @if ($heroImage)
                @if ($announcement->link_url)
                    <a href="{{ $announcement->link_url }}" target="_blank" rel="noopener noreferrer" class="block">
                @endif
                <picture>
                    @if ($heroMobile)
                        <source media="(max-width: 639px)" srcset="{{ $heroMobile }}">
                    @endif
                    <img src="{{ $heroImage }}" alt="{{ $heroAlt }}" class="block aspect-[4/1] w-full object-cover max-sm:aspect-[4/1]" fetchpriority="high">
                </picture>
                @if ($announcement->link_url)
                    </a>
                @endif
            @else
                <div @class(['px-6 py-8 pr-14 sm:py-12', 'text-center' => $announcement->center_text])>
                    @if ($announcement->title)
                        <p class="text-2xl font-bold sm:text-4xl">{{ $announcement->title }}</p>
                    @endif
                    <p @class(['mt-2 max-w-2xl text-base opacity-90 sm:text-lg', 'mx-auto' => $announcement->center_text])>{{ $announcement->message }}</p>
                    @if ($announcement->link_url && $announcement->link_label)
                        <a href="{{ $announcement->link_url }}" target="_blank" rel="noopener noreferrer" class="mt-4 inline-block rounded-full bg-white px-5 py-2 font-semibold text-slate-900 hover:bg-slate-100">{{ $announcement->link_label }}</a>
                    @endif
                </div>
            @endif
            @if ($announcement->dismissible)
                <button type="button" data-announcement-close aria-label="Close announcement" class="absolute right-2 top-2 cursor-pointer rounded-full bg-black/50 p-1.5 text-white hover:bg-black/70 focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
                    <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                </button>
            @endif
        </div>
    </div>
@elseif ($announcement)
    @php
        $colors = [
            'info' => 'border-sky-200 bg-sky-50 text-sky-950',
            'warning' => 'border-amber-300 bg-amber-100 text-amber-950',
            'success' => 'border-emerald-200 bg-emerald-50 text-emerald-950',
        ][$announcement->style] ?? 'border-sky-200 bg-sky-50 text-sky-950';
    @endphp
    <div role="status" data-announcement data-key="{{ $announcement->dismissKey() }}" @class(['border-b', $colors])>
        <div class="mx-auto flex max-w-5xl items-start gap-3 px-4 py-3 text-sm leading-relaxed sm:text-base">
            <p @class(['flex-1', 'text-center' => $announcement->center_text])>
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
