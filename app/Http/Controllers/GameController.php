<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\Round;
use App\Support\PlayAttempts;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Game page (PLAN.md §7 step 18). Picks the mode the visitor may play in:
 * ranked (approved player), guest (logged out, counted per device), or
 * practice (no live round, no attempts left, or an account awaiting
 * approval). Practice runs in the browser and submits nothing.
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

        $canCompete = $user === null || ($user->hasVerifiedEmail() && $user->isApproved());
        $attemptsLeft = $round && $canCompete ? PlayAttempts::left($round, $game, $request, $user) : 0;

        $mode = match (true) {
            $round === null, ! $canCompete, $attemptsLeft === 0 => 'practice',
            $user === null => 'guest',
            default => 'ranked',
        };

        return view('games.show', [
            'game' => $game,
            'round' => $round,
            'next' => $next,
            'mode' => $mode,
            'attemptsLeft' => $attemptsLeft,
            'pendingApproval' => $user !== null && ! $user->isApproved(),
            'unverified' => $user !== null && ! $user->hasVerifiedEmail(),
            'leaderboardRound' => $this->visibleRound($game, $now),
            // Practice plays the live round's puzzle, or the latest one that has started; never a future round's.
            'practiceSeed' => $round?->seed ?? $game->rounds()->where('starts_at', '<=', $now)->latest('starts_at')->value('seed'),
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
