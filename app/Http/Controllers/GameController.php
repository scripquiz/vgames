<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\Round;
use App\Support\PlayAttempts;
use App\Support\PracticeSeed;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Game page (PLAN.md §7 step 18). Picks the play mode: ranked, shown to players
 * as "Live" (approved player with attempts left in a live round), or practice
 * (unlimited, open to everyone). A player who could play Live gets it by default
 * and chooses practice with ?mode=practice. Practice runs in the browser and
 * submits nothing.
 */
class GameController extends Controller
{
    public function show(Request $request, Game $game): View
    {
        abort_unless($game->active, 404);

        $now = CarbonImmutable::instance(now())->utc();
        $user = $request->user();

        $round = $game->rounds()->liveAt($now)->first();
        $next = $round ? null : $game->rounds()->where('starts_at', '>', $now)->orderBy('starts_at')->first();

        $competitor = $user !== null && $user->hasVerifiedEmail() && $user->isApproved();
        // null: not a competitor, or nothing to compete in.
        $attemptsLeft = $round && $competitor ? PlayAttempts::left($round, $game, $user) : null;

        $canPlayLive = $attemptsLeft > 0;
        $mode = $canPlayLive && $request->query('mode') !== 'practice' ? 'ranked' : 'practice';

        return view('games.show', [
            'game' => $game,
            'round' => $round,
            'next' => $next,
            'mode' => $mode,
            'canPlayLive' => $canPlayLive,
            'attemptsLeft' => $attemptsLeft,
            'pendingApproval' => $user !== null && ! $user->isApproved(),
            'unverified' => $user !== null && ! $user->hasVerifiedEmail(),
            'leaderboardRound' => $this->visibleRound($game, $now),
            // Unranked play only: a Live attempt gets the round's seed from /start.
            'practiceSeed' => PracticeSeed::for($game, $now),
        ]);
    }

    private function visibleRound(Game $game, CarbonImmutable $now): ?Round
    {
        return $game->rounds()
            ->whereNotNull('finalized_at')
            ->where('ends_at', '<=', $now)
            ->where(fn ($q) => $q->whereNull('leaderboard_until')->orWhere('leaderboard_until', '>', $now))
            ->latest('ends_at')
            ->first();
    }
}
