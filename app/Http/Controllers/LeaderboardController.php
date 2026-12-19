<?php

namespace App\Http\Controllers;

use App\Enums\OverallPeriod;
use App\Models\Game;
use App\Models\Quiz;
use App\Models\Round;
use App\Services\RoundRanker;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Leaderboards (PLAN.md §7 step 19): overall standings, past winners, per-game boards. */
class LeaderboardController extends Controller
{
    public function index(Request $request, RoundRanker $ranker): View
    {
        $period = OverallPeriod::tryFrom((string) $request->query('period')) ?? OverallPeriod::Week;

        return view('leaderboards.index', [
            'period' => $period,
            'periods' => OverallPeriod::cases(),
            'rows' => $ranker->overall($period),
            'winners' => $ranker->pastWinners(),
            'games' => $this->gamesWithVisibleBoard($ranker),
        ]);
    }

    /**
     * Active games whose latest finalized, ended round has a leaderboard that
     * is visible right now (the same rule as show()) and has ranked players.
     *
     * @return Collection<int, Game>
     */
    private function gamesWithVisibleBoard(RoundRanker $ranker): Collection
    {
        $now = CarbonImmutable::instance(now())->utc();

        $latestRounds = Round::query()
            ->whereNotNull('finalized_at')
            ->where('ends_at', '<=', $now)
            ->orderByDesc('ends_at')
            ->get()
            ->unique('game_id')
            ->keyBy('game_id');

        return Game::query()
            ->where('active', true)
            ->where('retired', false)
            ->orderBy('name')
            ->get(['id', 'slug', 'name'])
            ->filter(function (Game $game) use ($latestRounds, $ranker, $now): bool {
                $round = $latestRounds->get($game->id);

                return $round?->leaderboardVisible($now) && $ranker->leaderboard($round) !== [];
            })
            ->values();
    }

    /**
     * The latest round of a game whose leaderboard is visible. A board is
     * shown only after its round ends and until its visibility window closes.
     */
    public function show(Game $game, RoundRanker $ranker): View|Response
    {
        if (! $game->isEnabled()) {
            return response()->view('games.unavailable', ['game' => $game], 404);
        }

        $now = CarbonImmutable::instance(now())->utc();

        $round = $game->rounds()
            ->whereNotNull('finalized_at')
            ->where('ends_at', '<=', $now)
            ->latest('ends_at')
            ->first();

        $visible = $round?->leaderboardVisible($now) ? $round : null;

        $live = $game->rounds()->liveAt($now)->first();

        return view('leaderboards.show', [
            'game' => $game,
            'round' => $visible,
            'rows' => $visible ? $ranker->leaderboard($visible) : [],
            'live' => $live,
            'quiz' => $visible && $game->slug === 'tamil-quiz' && $visible->puzzle_id
                ? Quiz::query()->with('questions')->find($visible->puzzle_id)
                : null,
        ]);
    }
}
