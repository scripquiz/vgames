<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\Round;
use App\Services\QuizClashEngine;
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
            ->where('active', true)->where('retired', false)
            ->where('slug', '!=', 'quiz-clash')
            ->with(['rounds' => fn ($q) => $q->where('ends_at', '>', $now)->orderBy('starts_at')])
            ->orderBy('name')
            ->get()
            // One card per live round (a game can run twice at once), else one card for its next round.
            ->flatMap(function (Game $game) use ($now): array {
                $live = $game->rounds->filter(fn (Round $round): bool => $round->starts_at <= $now);

                if ($live->isNotEmpty()) {
                    return $live->map(fn (Round $round): array => ['game' => $game, 'round' => $round, 'isLive' => true])->all();
                }

                return [['game' => $game, 'round' => $game->rounds->first(), 'isLive' => false]];
            })
            // A game with no live round and no Practice has nothing to play, so it gets no card.
            ->filter(fn (array $card): bool => $card['isLive'] || $card['game']->practice_availability->isOpen(false))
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
            ->whereHas('game', fn ($q) => $q->where('active', true)->where('retired', false))
            ->with('game')
            ->orderByDesc('ends_at')
            ->get()
            ->unique('game_id')
            ->sortBy('game.name')
            ->map(fn (Round $round) => [
                'round' => $round,
                'rows' => array_slice($ranker->leaderboard($round), 0, 5),
            ])
            ->filter(fn (array $board): bool => $board['rows'] !== [])
            ->values();

        $today = Round::query()
            ->whereHas('game', fn ($q) => $q->where('active', true)->where('retired', false))
            ->where('ends_at', '>', $now)
            ->whereDate('play_date', $now->setTimezone(config('vgames.site_timezone'))->toDateString())
            ->with('game')
            ->orderBy('starts_at')
            ->get();

        $quizClash = Game::query()->where('slug', 'quiz-clash')->where('active', true)->where('retired', false)->exists()
            ? app(QuizClashEngine::class)->currentSession()
            : null;

        return view('home', ['games' => $games, 'boards' => $boards, 'today' => $today, 'quizClash' => $quizClash]);
    }
}
