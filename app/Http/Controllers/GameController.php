<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\Round;
use App\Models\SlidePicture;
use App\Support\PlayAttempts;
use App\Support\PracticeSeed;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Game page (PLAN.md §7 step 18). Picks the play mode: ranked, shown to players
 * as "Live" (approved player with attempts left in a live round), or practice
 * (unlimited, open to everyone). A player who could play Live gets it by default
 * and chooses practice with ?mode=practice. Practice runs in the browser and
 * submits nothing.
 */
class GameController extends Controller
{
    public function show(Request $request, Game $game): View|RedirectResponse|Response
    {
        if (! $game->isEnabled()) {
            return response()->view('games.unavailable', ['game' => $game], 404);
        }

        if ($game->slug === 'quiz-clash') {
            return redirect()->route('quiz-clash.show');
        }

        $now = CarbonImmutable::instance(now())->utc();
        $user = $request->user();

        $round = $game->rounds()->liveAt($now)->first();
        $next = $round ? null : $game->rounds()->where('starts_at', '>', $now)->orderBy('starts_at')->first();

        $competitor = $user !== null && $user->hasVerifiedEmail() && $user->isApproved();
        // null: not a competitor, or nothing to compete in.
        $attemptsLeft = $round && $competitor ? PlayAttempts::left($round, $game, $user) : null;

        $canPlayLive = $attemptsLeft > 0;

        $practiceOpen = $game->practice_availability->isOpen($round !== null);
        if (! $practiceOpen && $request->query('mode') === 'practice') {
            return redirect()->route('games.show', $game);
        }

        $mode = $canPlayLive && $request->query('mode') !== 'practice' ? 'ranked' : 'practice';

        return view('games.show', [
            'game' => $game,
            'round' => $round,
            'next' => $next,
            'mode' => $mode,
            'canPlayLive' => $canPlayLive,
            'practiceOpen' => $practiceOpen,
            'practiceBlocked' => ! $practiceOpen && ! $canPlayLive,
            'otherPracticeGames' => ! $practiceOpen && $this->otherGameAllowsPractice($game, $now),
            'attemptsLeft' => $attemptsLeft,
            'pendingApproval' => $user !== null && ! $user->isApproved(),
            'unverified' => $user !== null && ! $user->hasVerifiedEmail(),
            'leaderboardRound' => $this->visibleRound($game, $now),
            // Unranked play only: a Live attempt gets the round's seed from /start.
            'practiceSeed' => PracticeSeed::for($game, $now),
            'gameConfig' => $game->slug === 'slide-puzzle'
                ? [...($game->config ?? []), 'pictures' => SlidePicture::practiceList()]
                : ($game->config ?? []),
        ]);
    }

    /** Whether any other game currently offers Practice. */
    private function otherGameAllowsPractice(Game $game, CarbonImmutable $now): bool
    {
        return Game::query()
            ->where('active', true)
            ->notRetired()
            ->whereKeyNot($game->getKey())
            ->withExists(['rounds as has_live_round' => fn ($q) => $q->liveAt($now)])
            ->get()
            ->contains(fn (Game $other): bool => $other->practice_availability->isOpen((bool) $other->has_live_round));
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
