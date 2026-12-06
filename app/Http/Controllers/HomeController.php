<?php

namespace App\Http\Controllers;

use App\Models\Round;
use App\Services\RoundRanker;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;

/** Home (PLAN.md §7 step 17): today's games with countdowns and the latest leaderboards. */
class HomeController extends Controller
{
    public function __invoke(RoundRanker $ranker): View
    {
        $now = CarbonImmutable::instance(now())->utc();

        $live = Round::query()
            ->liveAt($now)
            ->whereHas('game', fn ($q) => $q->where('active', true))
            ->with('game')
            ->get()
            ->sortBy('game.name')
            ->values();

        $boards = Round::query()
            ->whereNotNull('finalized_at')
            ->where('ends_at', '<=', $now)
            ->where(fn ($q) => $q->whereNull('leaderboard_until')->orWhere('leaderboard_until', '>', $now))
            ->whereHas('game', fn ($q) => $q->where('active', true))
            ->with('game')
            ->orderByDesc('ends_at')
            ->get()
            ->unique('game_id')
            ->sortBy('game.name')
            ->map(fn (Round $round) => [
                'round' => $round,
                'rows' => array_slice($ranker->leaderboard($round), 0, 5),
            ])
            ->values();

        return view('home', ['live' => $live, 'boards' => $boards]);
    }
}
