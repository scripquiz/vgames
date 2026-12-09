<?php

namespace App\Services;

use App\Models\Game;
use App\Models\Round;
use App\Models\RoundResult;
use App\Models\ScheduleEntry;
use App\Models\Score;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** The three ways an admin can remove a game: keep history, drop upcoming rounds, or erase everything. */
class GameDeleter
{
    public const KEEP_HISTORY = 'keep_history';

    public const UPCOMING_ONLY = 'upcoming_only';

    public const EVERYTHING = 'everything';

    /**
     * Counts shown in the confirmation dialog.
     *
     * @return array{rounds: int, upcoming: int, past: int, scores: int, players: int, live: int, entries: int}
     */
    public function counts(Game $game): array
    {
        $rounds = Round::query()->where('game_id', $game->id);
        $scores = Score::query()->whereIn('round_id', Round::query()->where('game_id', $game->id)->select('id'));

        return [
            'rounds' => (clone $rounds)->count(),
            'upcoming' => $this->upcoming($game)->count(),
            'past' => (clone $rounds)->where('starts_at', '<=', now())->count(),
            'scores' => (clone $scores)->count(),
            'players' => (clone $scores)->distinct()->count('user_id'),
            'live' => Round::query()->where('game_id', $game->id)->liveAt(now())->count(),
            'entries' => ScheduleEntry::query()->where('game_id', $game->id)->count(),
        ];
    }

    /**
     * Apply a delete option; returns the counts that were removed.
     *
     * @return array<string, int|string>
     */
    public function delete(Game $game, string $option): array
    {
        $before = $this->counts($game);

        DB::transaction(function () use ($game, $option): void {
            match ($option) {
                self::UPCOMING_ONLY => $this->upcoming($game)->delete(),
                self::EVERYTHING => $this->eraseEverything($game),
                default => $this->retire($game),
            };
        });

        if ($option === self::EVERYTHING) {
            Cache::forget('leaderboard:overall');
        }

        activity('games')->performedOn($game)->causedBy(auth()->user())
            ->withProperties(['option' => $option] + $before)
            ->log("Game deleted ({$option})");

        return ['option' => $option] + $before;
    }

    /** Unplayed rounds that have not started. */
    private function upcoming(Game $game): Builder
    {
        return Round::query()
            ->where('game_id', $game->id)
            ->where('starts_at', '>', now())
            ->whereDoesntHave('playSessions');
    }

    private function retire(Game $game): void
    {
        $this->upcoming($game)->delete();
        $game->forceFill(['retired' => true])->save();
        ScheduleEntry::query()->where('game_id', $game->id)->update(['active' => false]);
    }

    private function eraseEverything(Game $game): void
    {
        $roundIds = Round::query()->where('game_id', $game->id)->pluck('id');
        $userIds = Score::query()->whereIn('round_id', $roundIds)->pluck('user_id')
            ->merge(RoundResult::query()->whereIn('round_id', $roundIds)->pluck('user_id'))
            ->unique()->values();

        $roundIds->each(fn ($id) => Cache::forget("leaderboard:round:{$id}"));
        RoundResult::query()->whereIn('round_id', $roundIds)->delete();
        Score::query()->whereIn('round_id', $roundIds)->delete();
        Round::query()->whereIn('id', $roundIds)->delete();
        ScheduleEntry::query()->where('game_id', $game->id)->delete();
        $game->delete();

        app(RoundRanker::class)->rebuildOverall($userIds);
    }
}
