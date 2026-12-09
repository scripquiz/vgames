<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\Round;
use App\Services\RoundRanker;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;

/** Home (PLAN.md §7 step 17): every active game with its live or next round, and the latest leaderboards. */
class HomeController extends Controller
{
    public function __invoke(RoundRanker $ranker): View
    {
        $now = CarbonImmutable::instance(now())->utc();

        $games = Game::query()
            ->where('active', true)
            ->with(['rounds' => fn ($q) => $q->where('ends_at', '>', $now)->orderBy('starts_at')])
            ->orderBy('name')
            ->get()
            ->map(function (Game $game) use ($now): array {
                $round = $game->rounds->first();

                return ['game' => $game, 'round' => $round, 'isLive' => $round !== null && $round->starts_at <= $now];
            })
            // Live games first, then the soonest next round, unscheduled last. Ties keep name order.
            ->sortBy(fn (array $card): array => match (true) {
                $card['isLive'] => [0, 0],
                $card['round'] !== null => [1, $card['round']->starts_at->getTimestamp()],
                default => [2, 0],
            })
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

        return view('home', ['games' => $games, 'boards' => $boards]);
    }
}
