<?php

namespace App\Services;

use App\Models\Game;
use App\Models\Round;
use App\Models\ScheduleEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Creates the daily rounds from the schedule entries
 * (PLAN.md §7 step 12). Safe to run any number of times: a round that has
 * started or has play sessions is never changed.
 *
 * Each round also gets its puzzle here: no puzzle repeats until every LIVE
 * puzzle of that game has been used once (see pickPuzzleId()).
 */
class RoundScheduler
{
    /**
     * @return array{created: int, updated: int, removed: int}
     */
    public function generate(?CarbonImmutable $from = null, ?int $daysAhead = null): array
    {
        $tz = config('vgames.site_timezone');
        $today = ($from ?? CarbonImmutable::now($tz))->setTimezone($tz)->startOfDay();
        $daysAhead ??= (int) config('vgames.generate_days_ahead');

        $this->retireSpentOnceEntries($today);

        $entries = ScheduleEntry::query()->where('active', true)->with('game')->get();

        $stats = ['created' => 0, 'updated' => 0, 'removed' => 0];

        DB::transaction(function () use ($today, $daysAhead, $entries, &$stats) {
            for ($i = 0; $i <= $daysAhead; $i++) {
                $date = $today->addDays($i);
                $plans = $this->plansFor($date, $entries);
                $existing = Round::query()->whereDate('play_date', $date->toDateString())->get();

                $kept = [];
                foreach ($plans as $plan) {
                    $round = $existing->first(fn (Round $r) => ! isset($kept[$r->id]) && $r->game_id === $plan['game_id'] && $r->starts_at->equalTo($plan['starts_at']))
                        ?? $existing->first(fn (Round $r) => ! isset($kept[$r->id]) && $r->game_id === $plan['game_id'] && $this->isMutable($r) && ! $this->planMatchesAny($plans, $r));

                    $preferred = $plan['preferred_puzzle_id'];
                    unset($plan['preferred_puzzle_id']);

                    if ($round === null) {
                        Round::query()->create($plan + [
                            'puzzle_id' => $this->puzzleIdFor($plan['game_id'], null, $preferred),
                            'play_date' => $date->toDateString(),
                            'seed' => bin2hex(random_bytes(8)),
                        ]);
                        $stats['created']++;

                        continue;
                    }

                    $kept[$round->id] = true;
                    if (! $this->isMutable($round)) {
                        continue;
                    }

                    $round->fill($plan + ['puzzle_id' => $this->puzzleIdFor($plan['game_id'], $round, $preferred)]);
                    if ($round->isDirty()) {
                        $round->save();
                        $stats['updated']++;
                    }
                }

                foreach ($existing as $round) {
                    if (! isset($kept[$round->id]) && $this->isMutable($round)) {
                        $round->delete();
                        $stats['removed']++;
                    }
                }
            }

            $this->refreshLeaderboardWindows();
        });

        return $stats;
    }

    /**
     * What should run on this site-timezone date, in start order. Entries
     * overlap freely; only a once entry with no game means no game that day.
     *
     * @param  Collection<int, ScheduleEntry>  $entries  active entries only
     * @return list<array{game_id: int, starts_at: CarbonImmutable, ends_at: CarbonImmutable, preferred_puzzle_id: ?int}>
     */
    public function plansFor(CarbonImmutable $date, Collection $entries): array
    {
        $matching = $entries->filter(fn (ScheduleEntry $e) => $e->occursOn($date));
        $closed = $matching->contains(fn (ScheduleEntry $e) => $e->isSpecial() && $e->game_id === null);
        $chosen = $closed ? collect() : $matching;

        $plans = [];
        foreach ($chosen->sortBy([['priority', 'desc'], ['start_time', 'asc']]) as $entry) {
            $game = $entry->game;
            if ($game === null || ! $game->active || $game->retired) {
                continue;
            }

            [$h, $m] = array_map('intval', explode(':', $entry->start_time ?: config('vgames.round_start')));
            $starts = $date->setTime($h, $m)->utc();

            $plans[$game->id.'@'.$starts->timestamp] = [
                'game_id' => $game->id,
                'starts_at' => $starts,
                'ends_at' => $starts->addMinutes($entry->duration_minutes ?: 1440),
                'preferred_puzzle_id' => $game->slug === 'slide-puzzle' ? $entry->slide_picture_id : null,
            ];
        }

        $plans = array_values($plans);
        usort($plans, fn (array $a, array $b) => $a['starts_at'] <=> $b['starts_at']);

        return $plans;
    }

    /**
     * Whether some plan still wants this round at its exact start time.
     *
     * @param  list<array{game_id: int, starts_at: CarbonImmutable, ends_at: CarbonImmutable}>  $plans
     */
    private function planMatchesAny(array $plans, Round $round): bool
    {
        foreach ($plans as $plan) {
            if ($plan['game_id'] === $round->game_id && $round->starts_at->equalTo($plan['starts_at'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * The puzzle for a round of this game: the one it already has if that still
     * fits, otherwise a new pick. A puzzle pinned on the schedule entry wins
     * while it is still live. Null for games without a puzzle list.
     */
    private function puzzleIdFor(int $gameId, ?Round $round = null, ?int $preferred = null): ?int
    {
        $ids = Game::query()->find($gameId)?->verifierInstance()?->livePuzzleIds() ?? [];

        if ($ids === []) {
            return null;
        }

        if ($preferred !== null && in_array($preferred, $ids, true)) {
            return $preferred;
        }

        if ($round && $round->game_id === $gameId && in_array($round->puzzle_id, $ids, true)) {
            return $round->puzzle_id;
        }

        $history = Round::query()
            ->where('game_id', $gameId)
            ->whereNotNull('puzzle_id')
            ->when($round, fn ($q) => $q->whereKeyNot($round->id))
            ->orderBy('starts_at')
            ->pluck('puzzle_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return $this->pickPuzzleId($ids, $history);
    }

    /**
     * A random puzzle not yet used in the current cycle. A repeat in the history
     * marks the start of a new cycle. Once all are used, the next cycle begins,
     * never with the puzzle that was just played.
     *
     * @param  non-empty-list<int>  $ids
     * @param  list<int>  $history  earlier picks, oldest first
     */
    private function pickPuzzleId(array $ids, array $history): int
    {
        $used = [];
        foreach ($history as $id) {
            if (isset($used[$id])) {
                $used = [];
            }
            $used[$id] = true;
        }

        $candidates = array_values(array_filter($ids, fn (int $id) => ! isset($used[$id])));

        if ($candidates === []) {
            $last = $history[count($history) - 1];
            $candidates = array_values(array_diff($ids, [$last])) ?: $ids;
        }

        return $candidates[random_int(0, count($candidates) - 1)];
    }

    /** A once entry never matches again after its date, so switch it off and keep the active list to live events. */
    private function retireSpentOnceEntries(CarbonImmutable $today): void
    {
        ScheduleEntry::query()
            ->where('active', true)
            ->where('cadence', ScheduleEntry::SPECIAL)
            ->whereDate('start_date', '<', $today->toDateString())
            ->get()
            ->each(fn (ScheduleEntry $entry) => $entry->update(['active' => false]));
    }

    /** Rounds can be moved or removed only before anyone has played them. */
    private function isMutable(Round $round): bool
    {
        return $round->starts_at->isFuture() && ! $round->playSessions()->exists();
    }

    /** Each round's leaderboard stays up until that game's next round starts. */
    public function refreshLeaderboardWindows(): void
    {
        Game::query()->pluck('id')->each(function (int $gameId) {
            $rounds = Round::query()->where('game_id', $gameId)->orderBy('starts_at')->get();

            foreach ($rounds as $round) {
                $round->leaderboard_until = $rounds->first(fn (Round $next) => $next->starts_at->gt($round->starts_at))?->starts_at;
                if ($round->isDirty('leaderboard_until')) {
                    $round->saveQuietly();
                }
            }
        });
    }
}
