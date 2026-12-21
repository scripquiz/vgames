<?php

namespace App\Services;

use App\Models\PlaySession;
use App\Models\Round;
use App\Models\RoundResult;
use App\Models\Score;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Admin control over whole leaderboards: hide rounds from them, bring rounds
 * back, or reset them by removing every player's entries. The rounds stay.
 */
class LeaderboardManager
{
    private const CHUNK = 500;

    public function __construct(private RoundRanker $ranker) {}

    /**
     * What a reset of these rounds would remove. Only rounds somebody has
     * played are counted.
     *
     * @param  Builder<Round>  $rounds
     * @return array{rounds: int, entries: int, players: int}
     */
    public function counts(Builder $rounds): array
    {
        $scores = Score::query()->whereIn('round_id', $rounds->clone()->select('rounds.id'));

        return [
            'rounds' => $this->played($rounds)->count(),
            'entries' => $scores->clone()->count(),
            'players' => $scores->clone()->distinct()->count('user_id'),
        ];
    }

    /**
     * Remove all entries, results and used attempts, and take the rounds'
     * points off the players' overall totals.
     *
     * @param  Builder<Round>  $rounds
     * @return array{rounds: int, entries: int, players: int}
     */
    public function reset(Builder $rounds): array
    {
        [$played, $removed] = DB::transaction(function () use ($rounds): array {
            $played = $this->played($rounds)->with('game')->lockForUpdate()->get();
            $userIds = new Collection;
            $entries = 0;

            foreach (array_chunk($played->modelKeys(), self::CHUNK) as $ids) {
                $userIds = $userIds
                    ->merge(Score::query()->whereIn('round_id', $ids)->distinct()->pluck('user_id'))
                    ->merge(RoundResult::query()->whereIn('round_id', $ids)->distinct()->pluck('user_id'))
                    ->unique();

                RoundResult::query()->whereIn('round_id', $ids)->delete();
                $entries += Score::query()->whereIn('round_id', $ids)->delete();
                PlaySession::query()->whereIn('round_id', $ids)->delete();
            }

            $userIds = $userIds->filter()->values();
            $userIds->chunk(self::CHUNK)->each(fn (Collection $ids) => $this->ranker->rebuildOverall($ids->values()));

            return [$played, ['rounds' => $played->count(), 'entries' => $entries, 'players' => $userIds->count()]];
        });

        $this->forgetCaches($played);
        $this->log('Leaderboard reset', $played, $removed);

        return $removed;
    }

    /**
     * Take started rounds off every leaderboard, keeping their scores.
     *
     * @param  Builder<Round>  $rounds
     * @return int How many rounds were hidden.
     */
    public function hide(Builder $rounds): int
    {
        return $this->setHidden(
            $rounds->clone()->whereNull('hidden_at')->where('starts_at', '<=', now()->utc()),
            true,
        );
    }

    /**
     * Rank hidden rounds again from their kept scores.
     *
     * @param  Builder<Round>  $rounds
     * @return int How many rounds were restored.
     */
    public function restore(Builder $rounds): int
    {
        return $this->setHidden($rounds->clone()->whereNotNull('hidden_at'), false);
    }

    /** @param  Builder<Round>  $rounds */
    private function setHidden(Builder $rounds, bool $hidden): int
    {
        $changed = DB::transaction(function () use ($rounds, $hidden): Collection {
            $changed = $rounds->with('game')->lockForUpdate()->get();

            foreach ($changed as $round) {
                $round->forceFill(['hidden_at' => $hidden ? now() : null])->saveQuietly();
                $this->ranker->recalculate($round);
            }

            return $changed;
        });

        $this->forgetCaches($changed);
        $this->log(
            $hidden ? 'Hidden from leaderboards' : 'Restored to leaderboards',
            $changed,
            ['rounds' => $changed->count()],
        );

        return $changed->count();
    }

    /**
     * @param  Builder<Round>  $rounds
     * @return Builder<Round>
     */
    private function played(Builder $rounds): Builder
    {
        return $rounds->clone()->where(fn (Builder $q) => $q
            ->whereHas('playSessions')
            ->orWhereHas('scores')
            ->orWhereHas('results'));
    }

    /**
     * Runs after the commit, so no board is cached again from the old rows.
     *
     * @param  Collection<int, Round>  $rounds
     */
    private function forgetCaches(Collection $rounds): void
    {
        $rounds->each(fn (Round $round) => Cache::forget($round->leaderboardCacheKey()));
        Cache::forget('leaderboard:overall');
    }

    /**
     * One activity entry for the whole action.
     *
     * @param  Collection<int, Round>  $rounds
     * @param  array<string, int>  $totals
     */
    private function log(string $description, Collection $rounds, array $totals): void
    {
        if ($rounds->isEmpty()) {
            return;
        }

        $games = $rounds->pluck('game')->filter()->unique('id');
        $activity = activity('games')
            ->causedBy(auth()->user())
            ->withProperties([
                ...$totals,
                'games' => $games->pluck('name')->values()->all(),
                'round_ids' => $rounds->pluck('id')->all(),
            ]);

        if ($games->count() === 1) {
            $activity->performedOn($games->first());
        }

        $activity->log($description);
    }
}
