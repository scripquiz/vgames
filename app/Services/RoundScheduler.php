<?php

namespace App\Services;

use App\Models\Game;
use App\Models\Round;
use App\Models\ScheduleOverride;
use App\Models\ScheduleSlot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Creates the daily rounds from the weekday schedule and date overrides
 * (PLAN.md §7 step 12). Safe to run any number of times: a round that has
 * started or has play sessions is never changed.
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

        $slots = ScheduleSlot::query()->with('game')->get()->keyBy('weekday');
        $overrides = ScheduleOverride::query()
            ->whereBetween('date', [$today->toDateString(), $today->addDays($daysAhead)->toDateString()])
            ->with('game')
            ->get()
            ->keyBy(fn (ScheduleOverride $o) => $o->date->toDateString());

        $stats = ['created' => 0, 'updated' => 0, 'removed' => 0];

        DB::transaction(function () use ($today, $daysAhead, $slots, $overrides, &$stats) {
            for ($i = 0; $i <= $daysAhead; $i++) {
                $date = $today->addDays($i);
                $plan = $this->planFor($date, $slots, $overrides);
                $existing = Round::query()->whereDate('play_date', $date->toDateString())->first();

                if ($existing && ! $this->isMutable($existing)) {
                    continue;
                }

                if ($plan === null) {
                    if ($existing) {
                        $existing->delete();
                        $stats['removed']++;
                    }

                    continue;
                }

                if ($existing === null) {
                    Round::query()->create($plan + [
                        'play_date' => $date->toDateString(),
                        'seed' => bin2hex(random_bytes(8)),
                    ]);
                    $stats['created']++;

                    continue;
                }

                $existing->fill($plan);
                if ($existing->isDirty()) {
                    $existing->save();
                    $stats['updated']++;
                }
            }

            $this->refreshLeaderboardWindows();
        });

        return $stats;
    }

    /**
     * What should run on this site-timezone date: the override if there is
     * one, otherwise the weekday slot. Null means no round.
     *
     * @param  Collection<int, ScheduleSlot>  $slots
     * @param  Collection<string, ScheduleOverride>  $overrides
     * @return array{game_id: int, starts_at: CarbonImmutable, ends_at: CarbonImmutable}|null
     */
    public function planFor(CarbonImmutable $date, Collection $slots, Collection $overrides): ?array
    {
        $slot = $slots->get($date->isoWeekday());
        $override = $overrides->get($date->toDateString());

        if ($override) {
            if ($override->game_id === null || ! $override->game?->active) {
                return null;
            }

            $game = $override->game;
            $startTime = $override->start_time ?? $slot?->start_time ?? config('vgames.round_start');
            $duration = $override->duration_minutes ?? $slot?->duration_minutes ?? 1440;
        } else {
            if ($slot === null || ! $slot->game?->active) {
                return null;
            }

            $game = $slot->game;
            $startTime = $slot->start_time;
            $duration = $slot->duration_minutes;
        }

        [$h, $m] = array_map('intval', explode(':', $startTime));
        $starts = $date->setTime($h, $m)->utc();

        return [
            'game_id' => $game->id,
            'starts_at' => $starts,
            'ends_at' => $starts->addMinutes($duration),
        ];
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

            foreach ($rounds as $i => $round) {
                $round->leaderboard_until = $rounds->get($i + 1)?->starts_at;
                if ($round->isDirty('leaderboard_until')) {
                    $round->saveQuietly();
                }
            }
        });
    }
}
