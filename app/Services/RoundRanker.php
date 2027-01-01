<?php

namespace App\Services;

use App\Enums\OverallPeriod;
use App\Enums\ScoreRule;
use App\Enums\SortDirection;
use App\Models\Game;
use App\Models\OverallArchive;
use App\Models\Round;
use App\Models\RoundResult;
use App\Models\Score;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Ranks a round (PLAN.md §7 step 14). Only approved players are ranked and
 * flagged scores never count. Tie-breaks: score (by the game's direction),
 * then shorter duration, then whoever submitted first.
 */
class RoundRanker
{
    /**
     * Each approved player's counting score, best first.
     *
     * @return Collection<int, Score>
     */
    public function standings(Round $round): Collection
    {
        $game = $round->game;
        $direction = $game->sort_direction;

        $scores = Score::query()
            ->where('round_id', $round->id)
            ->counting()
            ->whereIn('user_id', User::query()->approved()->select('id'))
            ->get();

        if ($game->ranksFirstSolve()) {
            return $scores
                ->filter(fn (Score $s) => $s->score > 0)
                ->groupBy('user_id')
                ->map(fn (Collection $mine) => $mine->sort(fn (Score $a, Score $b) => $this->compareFirstSolve($a, $b))->first())
                ->sort(fn (Score $a, Score $b) => $this->compareFirstSolve($a, $b))
                ->values();
        }

        return $scores
            ->groupBy('user_id')
            ->map(fn (Collection $mine) => $game->score_rule === ScoreRule::First
                ? $mine->sort(fn (Score $a, Score $b) => [$a->created_at, $a->id] <=> [$b->created_at, $b->id])->first()
                : $mine->sort(fn (Score $a, Score $b) => $this->compare($direction, $a, $b))->first())
            ->sort(fn (Score $a, Score $b) => $this->compare($direction, $a, $b))
            ->values();
    }

    /** Negative when $a ranks ahead of $b. */
    public function compare(SortDirection $direction, Score $a, Score $b): int
    {
        if ($a->score !== $b->score) {
            return $direction->better($a->score, $b->score) ? -1 : 1;
        }

        return [$a->duration_ms, $a->created_at, $a->id] <=> [$b->duration_ms, $b->created_at, $b->id];
    }

    /** First-solve games: earliest solve first, then fewer guesses, then shorter duration. */
    private function compareFirstSolve(Score $a, Score $b): int
    {
        return [$a->created_at, $a->score, $a->duration_ms, $a->id] <=> [$b->created_at, $b->score, $b->duration_ms, $b->id];
    }

    /** Points for a final rank, from the admin-editable rank points table. */
    public function pointsFor(int $rank): int
    {
        return Setting::rankPoints()[$rank - 1] ?? Setting::rankPointsOther();
    }

    /**
     * Write round_results, refresh the overall points of everyone affected and
     * mark the round finalized. Safe to re-run: this is also "recalculate".
     * A round hidden from leaderboards ranks nobody and awards no points. A game
     * that does not count towards overall is ranked as usual, without points.
     */
    public function finalize(Round $round): void
    {
        DB::transaction(function () use ($round) {
            $before = RoundResult::query()->where('round_id', $round->id)->pluck('user_id');

            RoundResult::query()->where('round_id', $round->id)->delete();

            $now = now();
            $awardsPoints = (bool) $round->game()->value('counts_towards_overall');
            $standings = $round->hidden_at === null ? $this->standings($round) : new Collection;
            $rows = $standings->values()->map(fn (Score $s, int $i) => [
                'round_id' => $round->id,
                'user_id' => $s->user_id,
                'score_id' => $s->id,
                'rank' => $i + 1,
                'score' => $s->score,
                'duration_ms' => $s->duration_ms,
                'overall_points' => $awardsPoints ? $this->pointsFor($i + 1) : 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($rows->isNotEmpty()) {
                RoundResult::query()->insert($rows->all());
            }

            $round->forceFill(['finalized_at' => $round->finalized_at ?? $now])->saveQuietly();

            $this->rebuildOverall($before->merge($rows->pluck('user_id'))->unique()->values());
        });

        Cache::forget($round->leaderboardCacheKey());
        Cache::forget('leaderboard:overall');
    }

    /**
     * Re-rank a round after an admin changed its scores. Rounds that are still
     * running are ranked when they end, so nothing is written for them yet.
     */
    public function recalculate(Round $round): bool
    {
        if ($round->finalized_at === null) {
            return false;
        }

        $this->finalize($round);

        return true;
    }

    /**
     * Re-rank every finalized round a user has scores in: used when they are
     * approved, unapproved or removed, which changes who is ranked.
     */
    public function recalculateForUser(User $user): int
    {
        $rounds = Round::query()
            ->whereNotNull('finalized_at')
            ->whereIn('id', Score::query()->where('user_id', $user->id)->select('round_id'))
            ->get();

        $rounds->each(fn (Round $round) => $this->finalize($round));

        return $rounds->count();
    }

    /** Forget the cached leaderboards a user appears on, e.g. after a rename. */
    public function forgetLeaderboardsFor(User $user): void
    {
        Round::query()
            ->whereIn('id', RoundResult::query()->where('user_id', $user->id)->select('round_id'))
            ->get()
            ->each(fn (Round $round) => Cache::forget($round->leaderboardCacheKey()));

        Cache::forget('leaderboard:overall');
    }

    /** Rounds that have ended but are not finalized yet. */
    public function finalizeDue(): int
    {
        $due = Round::query()->whereNull('finalized_at')->where('ends_at', '<=', now())->get();
        $due->each(fn (Round $round) => $this->finalize($round));

        return $due->count();
    }

    /**
     * Take a game's points out of overall, or put them back, after its
     * "counts towards overall" switch changed. Ranks are left as they are, so
     * past winners and boards that were reset stay that way.
     */
    public function reapplyPoints(Game $game): void
    {
        $rounds = Round::query()
            ->whereIn('id', RoundResult::query()->select('round_id'))
            ->where('game_id', $game->id)
            ->get();

        DB::transaction(function () use ($game, $rounds): void {
            $results = fn () => RoundResult::query()->whereIn('round_id', $rounds->pluck('id'));

            if ($game->counts_towards_overall) {
                foreach ($results()->distinct()->pluck('rank') as $rank) {
                    $results()->where('rank', $rank)->update(['overall_points' => $this->pointsFor($rank)]);
                }
            } else {
                $results()->update(['overall_points' => 0]);
            }

            $this->rebuildOverall($results()->distinct()->pluck('user_id'));
        });

        $rounds->each(fn (Round $round) => Cache::forget($round->leaderboardCacheKey()));
        Cache::forget('leaderboard:overall');
    }

    /**
     * Recompute each user's week/month/all-time totals from their round results,
     * leaving out games that do not count towards overall.
     *
     * @param  Collection<int, int>  $userIds
     */
    public function rebuildOverall(Collection $userIds): void
    {
        if ($userIds->isEmpty()) {
            return;
        }

        $results = RoundResult::query()
            ->whereIn('user_id', $userIds)
            ->join('rounds', 'rounds.id', '=', 'round_results.round_id')
            ->join('games', 'games.id', '=', 'rounds.game_id')
            ->where('games.counts_towards_overall', true)
            ->get(['round_results.user_id', 'round_results.overall_points', 'rounds.starts_at']);

        $now = now();
        $rows = [];
        foreach ($results as $r) {
            $startsAt = Carbon::parse($r->starts_at, 'UTC');
            foreach (OverallPeriod::cases() as $period) {
                $key = "{$r->user_id}|{$period->value}|{$period->keyFor($startsAt)}";
                $rows[$key] ??= [
                    'user_id' => $r->user_id,
                    'period_type' => $period->value,
                    'period_key' => $period->keyFor($startsAt),
                    'points' => 0,
                    'rounds_played' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $rows[$key]['points'] += $r->overall_points;
                $rows[$key]['rounds_played']++;
            }
        }

        OverallArchive::query()->whereIn('user_id', $userIds)->delete();
        foreach (array_chunk(array_values($rows), 500) as $chunk) {
            OverallArchive::query()->insert($chunk);
        }
    }

    /**
     * The public leaderboard of a finalized round, cached until it changes.
     * Players who scored 0 are left off the board.
     *
     * @return list<array{rank: int, name: string, score: int, duration_ms: int, points: int, solved_at: ?string}>
     */
    public function leaderboard(Round $round): array
    {
        return array_values(array_filter(
            $this->rankedResults($round),
            fn (array $row): bool => $row['score'] > 0,
        ));
    }

    /**
     * Every ranked result of a round, cached until it changes.
     *
     * @return list<array{rank: int, name: string, score: int, duration_ms: int, points: int, solved_at: ?string}>
     */
    private function rankedResults(Round $round): array
    {
        return Cache::rememberForever($round->leaderboardCacheKey(), fn () => RoundResult::query()
            ->where('round_results.round_id', $round->id)
            ->join('users', 'users.id', '=', 'round_results.user_id')
            ->leftJoin('scores', 'scores.id', '=', 'round_results.score_id')
            ->orderBy('rank')
            ->get(['rank', 'users.leaderboard_name', 'round_results.score', 'round_results.duration_ms', 'overall_points', 'scores.created_at as solved_at'])
            ->map(fn ($r) => [
                'rank' => (int) $r->rank,
                'name' => (string) $r->leaderboard_name,
                'score' => (int) $r->score,
                'duration_ms' => (int) $r->duration_ms,
                'points' => (int) $r->overall_points,
                'solved_at' => $r->solved_at === null ? null : Carbon::parse($r->solved_at, 'UTC')->toIso8601String(),
            ])
            ->all());
    }

    /**
     * Overall standings for a period (the current one unless a key is given).
     * Every period shares the 'leaderboard:overall' cache entry, so the
     * forgets in finalize() and forgetLeaderboardsFor() clear them all.
     *
     * @return list<array{rank: int, name: string, points: int, rounds: int}>
     */
    public function overall(OverallPeriod $period, ?string $key = null, int $limit = 50): array
    {
        $key ??= $period->keyFor(now());
        $slot = "{$period->value}|{$key}|{$limit}";

        $cached = Cache::get('leaderboard:overall', []);
        if (is_array($cached) && array_key_exists($slot, $cached)) {
            return $cached[$slot];
        }

        $rows = OverallArchive::query()
            ->where('overall_archive.period_type', $period->value)
            ->where('overall_archive.period_key', $key)
            ->where('overall_archive.points', '>', 0)
            ->join('users', 'users.id', '=', 'overall_archive.user_id')
            ->whereIn('users.id', User::query()->approved()->select('id'))
            ->orderByDesc('overall_archive.points')
            ->orderByDesc('overall_archive.rounds_played')
            ->orderBy('users.leaderboard_name')
            ->limit($limit)
            ->get(['users.leaderboard_name', 'overall_archive.points', 'overall_archive.rounds_played'])
            ->values()
            ->map(fn ($r, int $i) => [
                'rank' => $i + 1,
                'name' => (string) $r->leaderboard_name,
                'points' => (int) $r->points,
                'rounds' => (int) $r->rounds_played,
            ])
            ->all();

        $cached = is_array($cached) ? $cached : [];
        $cached[$slot] = $rows;
        Cache::forever('leaderboard:overall', $cached);

        return $rows;
    }

    /**
     * Winners of the most recent finalized rounds, newest first.
     *
     * @return list<array{game: string, slug: string, starts_at: Carbon, name: string, score: int, duration_ms: int, first_solve: bool}>
     */
    public function pastWinners(int $limit = 20): array
    {
        return RoundResult::query()
            ->where('rank', 1)
            ->where('round_results.score', '>', 0)
            ->join('rounds', 'rounds.id', '=', 'round_results.round_id')
            ->join('games', 'games.id', '=', 'rounds.game_id')
            ->join('users', 'users.id', '=', 'round_results.user_id')
            ->whereNotNull('rounds.finalized_at')
            ->where('rounds.ends_at', '<=', now()->utc())
            ->orderByDesc('rounds.ends_at')
            ->orderBy('games.name')
            ->limit($limit)
            ->get(['games.name as game_name', 'games.slug', 'games.config as game_config', 'rounds.starts_at', 'users.leaderboard_name', 'round_results.score', 'round_results.duration_ms'])
            ->map(fn ($r) => [
                'game' => (string) $r->game_name,
                'slug' => (string) $r->slug,
                'starts_at' => Carbon::parse($r->starts_at, 'UTC'),
                'name' => (string) $r->leaderboard_name,
                'score' => (int) $r->score,
                'duration_ms' => (int) $r->duration_ms,
                'first_solve' => (json_decode((string) $r->game_config, true)['ranking'] ?? null) === 'first_solve',
            ])
            ->all();
    }
}
