@props(['game', 'subject' => null, 'url', 'startsAt' => null, 'endsAt' => null, 'isLive' => false, 'showsPractice' => false, 'isMultiplayer' => false, 'showsCountdown' => false, 'isFeatured' => false])

@use('App\Support\Format')

@php
    // The part of each picture that fills the square crop.
    $squareCrops = [
        'word-search' => '71 -19 178 178',
        'name-search' => '108 12 118 118',
        'tamil-quiz' => '104 10 112 112',
        'slide-puzzle' => '95 1 130 130',
        'book-tap' => '106 12 108 108',
        'book-order' => '70 -24 180 180',
        'book-order-english' => '70 -24 180 180',
        'book-swipe' => '76 -18 168 168',
        'flip-and-pair' => '92 -4 136 136',
        'quiz-clash' => '108 14 104 104',
        'wordle' => '84 -10 152 152',
    ];
    $hasArt = isset($squareCrops[$game->slug]);
    $art = 'partials.game-art.'.($hasArt ? $game->slug : 'default');
    $startsSoon = ! $isLive && $startsAt && $showsCountdown;
@endphp

<a href="{{ $url }}" data-game="{{ $game->slug }}" @class(['game-card', 'is-live' => $isLive, 'is-featured' => $isFeatured])>
    <svg class="game-card-wide" aria-hidden="true" viewBox="0 0 320 132" preserveAspectRatio="xMidYMid slice">@include($art)</svg>
    <svg class="game-card-square" aria-hidden="true" viewBox="{{ $squareCrops[$game->slug] ?? '110 16 100 100' }}" preserveAspectRatio="xMidYMid slice">@include($art)</svg>

    <div class="game-card-text">
        <div class="game-card-status">
            @if ($isLive)
                <span class="game-card-pill game-card-pill-live"><span class="game-card-dot" aria-hidden="true"></span>Live now</span>
            @endif
            @if ($startsSoon)
                <span class="game-card-pill game-card-pill-soon">Live soon</span>
            @endif
            @if (! $isLive && $showsPractice)
                <span class="game-card-pill">Practice open</span>
            @endif
            @if (! $isLive && ! $startsSoon && ! $showsPractice)
                <span class="game-card-pill game-card-pill-quiet">Coming up</span>
            @endif
            @if ($isMultiplayer)
                <span class="game-card-multiplayer">
                    <svg aria-hidden="true" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="9" cy="8" r="4"/><path d="M2 21 Q2 14 9 14 T16 21 M16 4 Q20 5 20 8 T16 12 M19 15 Q22 17 22 21"/></svg>
                    Multiplayer
                </span>
            @endif
        </div>
        <div>
            <h3>{{ $game->name }}</h3>
            @if ($subject)
                <p class="game-card-subject">{{ $subject }}</p>
            @endif
        </div>
        @if ($game->description)
            <p class="game-card-description">{{ $game->description }}</p>
        @endif
    </div>

    <div class="game-card-foot">
        <p>
            @if ($isLive)
                Ends in
                <strong data-countdown="{{ $endsAt->toIso8601String() }}" data-countdown-reload>{{ Format::local($endsAt) }}</strong>
            @elseif ($startsSoon)
                Live starts in
                <strong data-countdown="{{ $startsAt->toIso8601String() }}" data-countdown-reload>{{ Format::local($startsAt) }}</strong>
            @elseif ($startsAt)
                Next live
                <strong>{{ Format::local($startsAt) }}</strong>
            @else
                Next live
                <strong>Not scheduled yet</strong>
            @endif
        </p>
        <span class="game-card-button">{{ $isLive ? 'Play live' : ($showsPractice ? 'Practise' : 'View') }}</span>
    </div>
</a>
