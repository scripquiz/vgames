<?php

namespace App\Services;

use App\Models\PlaySession;
use App\Models\Round;
use App\Models\RoundResult;
use App\Models\Score;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Removes one round together with its play sessions, scores and results; the game stays. */
class RoundDeleter
{
    /**
     * @return array{sessions: int, scores: int}
     */
    public function delete(Round $round): array
    {
        $userIds = Score::query()->where('round_id', $round->id)->pluck('user_id')
            ->merge(RoundResult::query()->where('round_id', $round->id)->pluck('user_id'))
            ->unique()->values();

        $removed = DB::transaction(function () use ($round): array {
            $scores = Score::query()->where('round_id', $round->id)->count();
            $sessions = PlaySession::query()->where('round_id', $round->id)->count();

            RoundResult::query()->where('round_id', $round->id)->delete();
            Score::query()->where('round_id', $round->id)->delete();
            PlaySession::query()->where('round_id', $round->id)->delete();
            $round->delete();

            return ['sessions' => $sessions, 'scores' => $scores];
        });

        Cache::forget($round->leaderboardCacheKey());
        Cache::forget('leaderboard:overall');
        app(RoundRanker::class)->rebuildOverall($userIds);
        app(RoundScheduler::class)->refreshLeaderboardWindows();

        activity('games')->performedOn($round->game)->causedBy(auth()->user())
            ->withProperties(['round_id' => $round->id, 'play_date' => $round->play_date->toDateString()] + $removed)
            ->log('Round deleted');

        return $removed;
    }
}
