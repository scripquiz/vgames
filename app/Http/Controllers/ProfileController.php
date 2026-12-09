<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\Round;
use App\Models\RoundResult;
use App\Models\Score;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Profile (PLAN.md §7 step 20): status, history, personal bests, streaks, account deletion. */
class ProfileController extends Controller
{
    public function show(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        $history = RoundResult::query()
            ->where('round_results.user_id', $user->id)
            ->join('rounds', 'rounds.id', '=', 'round_results.round_id')
            ->join('games', 'games.id', '=', 'rounds.game_id')
            ->orderByDesc('rounds.play_date')
            ->orderByDesc('rounds.starts_at')
            ->limit(20)
            ->get(['round_results.rank', 'round_results.score', 'round_results.duration_ms', 'round_results.overall_points',
                'rounds.play_date', 'rounds.starts_at', 'games.name as game_name', 'games.slug as game_slug']);

        $stats = RoundResult::query()
            ->where('user_id', $user->id)
            ->selectRaw('count(*) as rounds, coalesce(sum(overall_points), 0) as points, sum(case when `rank` = 1 then 1 else 0 end) as wins')
            ->first();

        return view('profile', [
            'user' => $user,
            'history' => $history,
            'stats' => [
                'rounds' => (int) $stats->rounds,
                'points' => (int) $stats->points,
                'wins' => (int) $stats->wins,
            ],
            'bests' => $this->bests($user),
            'streaks' => $this->streaks($user),
        ]);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('deleteAccount', [
            'current_password' => ['required', 'current_password'],
        ]);

        // Soft delete; UserObserver re-ranks the rounds an approved user was in.
        $request->user()->delete();

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('status', 'account-deleted');
    }

    /**
     * The user's best counting score in each game they have played.
     *
     * @return list<array{game: string, slug: string, score: int, duration_ms: int, starts_at: CarbonImmutable}>
     */
    private function bests(User $user): array
    {
        $scores = Score::query()
            ->where('scores.user_id', $user->id)
            ->counting()
            ->join('rounds', 'rounds.id', '=', 'scores.round_id')
            ->get(['scores.score', 'scores.duration_ms', 'rounds.game_id', 'rounds.starts_at']);

        $games = Game::query()->whereIn('id', $scores->pluck('game_id')->unique())->get()->keyBy('id');

        return $scores->groupBy('game_id')
            ->map(function ($mine, $gameId) use ($games) {
                $game = $games[$gameId];
                $best = $mine->sort(fn ($a, $b) => $a->score === $b->score
                    ? $a->duration_ms <=> $b->duration_ms
                    : ($game->sort_direction->better($a->score, $b->score) ? -1 : 1))->first();

                return [
                    'game' => $game->name,
                    'slug' => $game->slug,
                    'score' => (int) $best->score,
                    'duration_ms' => (int) $best->duration_ms,
                    'starts_at' => CarbonImmutable::parse($best->starts_at, 'UTC'),
                ];
            })
            ->sortBy('game')
            ->values()
            ->all();
    }

    /**
     * Consecutive round days with at least one score. The current streak is
     * still alive if the user played the latest round or the one before it.
     *
     * @return array{current: int, best: int}
     */
    private function streaks(User $user): array
    {
        $dates = Score::query()
            ->where('scores.user_id', $user->id)
            ->join('rounds', 'rounds.id', '=', 'scores.round_id')
            ->distinct()
            ->pluck('rounds.play_date')
            ->map(fn ($d) => CarbonImmutable::parse($d)->toDateString())
            ->unique()
            ->sort()
            ->values();

        if ($dates->isEmpty()) {
            return ['current' => 0, 'best' => 0];
        }

        $best = $run = 1;
        for ($i = 1; $i < $dates->count(); $i++) {
            $consecutive = CarbonImmutable::parse($dates[$i - 1])->addDay()->toDateString() === $dates[$i];
            $run = $consecutive ? $run + 1 : 1;
            $best = max($best, $run);
        }

        $latest = Round::query()
            ->where('starts_at', '<=', CarbonImmutable::instance(now())->utc())
            ->max('play_date');
        $latest = $latest ? CarbonImmutable::parse($latest) : CarbonImmutable::now(config('vgames.site_timezone'));
        $alive = $dates->last() >= $latest->subDay()->toDateString();

        return ['current' => $alive ? $run : 0, 'best' => $best];
    }
}
