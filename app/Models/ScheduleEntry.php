<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ScheduleEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * One line of the schedule: which game runs, when, and how often. Dates are
 * site-timezone calendar dates. A once entry replaces everything else on
 * its date; a once entry with no game means "no game that day".
 */
#[Fillable([
    'game_id', 'slide_picture_id', 'cadence', 'start_date', 'start_time', 'duration_minutes', 'weekdays',
    'month_day', 'month_nth', 'month_weekday', 'recurring', 'occurrences', 'end_date',
    'active', 'note', 'priority',
])]
class ScheduleEntry extends Model
{
    /** @use HasFactory<ScheduleEntryFactory> */
    use HasFactory, LogsActivity;

    public const SPECIAL = 'special';

    public const DAILY = 'daily';

    public const WEEKLY = 'weekly';

    public const MONTHLY = 'monthly';

    public const CADENCES = [
        self::SPECIAL => 'Once (one-time game round)',
        self::DAILY => 'Daily',
        self::WEEKLY => 'Weekly',
        self::MONTHLY => 'Monthly',
    ];

    public const WEEKDAYS = [
        1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday',
        5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday',
    ];

    public const NTH = [1 => 'First', 2 => 'Second', 3 => 'Third', 4 => 'Fourth', 5 => 'Last'];

    /** Longest stretch of days scanned when counting occurrences. */
    private const MAX_SCAN_DAYS = 3700;

    protected $attributes = [
        'cadence' => self::WEEKLY,
        'duration_minutes' => 1440,
        'recurring' => true,
        'active' => true,
        'priority' => 0,
    ];

    protected function casts(): array
    {
        return [
            'slide_picture_id' => 'integer',
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'weekdays' => 'array',
            'duration_minutes' => 'integer',
            'month_day' => 'integer',
            'month_nth' => 'integer',
            'month_weekday' => 'integer',
            'occurrences' => 'integer',
            'priority' => 'integer',
            'recurring' => 'boolean',
            'active' => 'boolean',
        ];
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    /**
     * The Slide Puzzle picture an admin pinned to this entry's rounds, if any.
     */
    public function slidePicture(): BelongsTo
    {
        return $this->belongsTo(SlidePicture::class);
    }

    /**
     * Entries switched on whose game is enabled. "No game" dates count too.
     */
    public function scopeRunning(Builder $query): Builder
    {
        return $query->where('active', true)
            ->where(fn (Builder $q): Builder => $q
                ->whereNull('game_id')
                ->orWhereHas('game', fn (Builder $game): Builder => $game->enabled()));
    }

    public function isSpecial(): bool
    {
        return $this->cadence === self::SPECIAL;
    }

    /**
     * Whether this entry runs on the given site-timezone calendar date.
     */
    public function occursOn(CarbonImmutable $date): bool
    {
        $date = CarbonImmutable::parse($date->toDateString());
        $start = $this->startDay();

        if ($date->lt($start) || ($this->end_date !== null && $date->gt($this->endDay()))) {
            return false;
        }
        if ($this->isSpecial() || ! $this->recurring) {
            return $date->equalTo($start);
        }
        if (! $this->matchesPattern($date)) {
            return false;
        }
        if ($this->occurrences === null) {
            return true;
        }

        return $this->occurrenceNumber($date) <= $this->occurrences;
    }

    /**
     * The next dates this entry runs on or after $from, for the admin preview.
     *
     * @return list<CarbonImmutable>
     */
    public function nextDates(CarbonImmutable $from, int $limit = 4): array
    {
        $from = CarbonImmutable::parse($from->toDateString());
        $start = $this->startDay();
        $last = $from->addDays(self::MAX_SCAN_DAYS);

        if ($this->end_date !== null && $this->endDay()->lt($last)) {
            $last = $this->endDay();
        }

        if ($this->isSpecial() || ! $this->recurring) {
            return $start->gte($from) && $start->lte($last) ? [$start] : [];
        }

        // A capped entry is counted from its start date, in one pass, so earlier runs use up the cap.
        if ($this->occurrences !== null) {
            $capEnd = $start->addDays(self::MAX_SCAN_DAYS - 1);
            $last = $capEnd->lt($last) ? $capEnd : $last;
        }

        $dates = [];
        $count = 0;
        $day = $this->occurrences === null && $start->lt($from) ? $from : $start;

        while (count($dates) < $limit && $day->lte($last)) {
            if ($this->matchesPattern($day)) {
                $count++;
                if ($this->occurrences !== null && $count > $this->occurrences) {
                    break;
                }
                if ($day->gte($from)) {
                    $dates[] = $day;
                }
            }
            $day = $day->addDay();
        }

        return $dates;
    }

    public function startDay(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->start_date->toDateString());
    }

    private function endDay(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->end_date->toDateString());
    }

    private function matchesPattern(CarbonImmutable $date): bool
    {
        return match ($this->cadence) {
            self::DAILY => true,
            self::WEEKLY => in_array($date->isoWeekday(), $this->weekdayList(), true),
            self::MONTHLY => $this->matchesMonthly($date),
            default => false,
        };
    }

    /**
     * @return list<int>
     */
    private function weekdayList(): array
    {
        $days = array_map('intval', $this->weekdays ?? []);

        return $days === [] ? [$this->startDay()->isoWeekday()] : array_values($days);
    }

    private function matchesMonthly(CarbonImmutable $date): bool
    {
        if ($this->month_nth !== null) {
            $weekday = $this->month_weekday ?? $this->startDay()->isoWeekday();
            if ($date->isoWeekday() !== $weekday) {
                return false;
            }
            $nth = intdiv($date->day - 1, 7) + 1;

            return $this->month_nth === 5
                ? $date->addWeek()->month !== $date->month
                : $nth === $this->month_nth;
        }

        $day = min($this->month_day ?? $this->startDay()->day, $date->daysInMonth);

        return $date->day === $day;
    }

    private function occurrenceNumber(CarbonImmutable $date): int
    {
        $count = 0;
        $day = $this->startDay();
        $stop = $day->addDays(self::MAX_SCAN_DAYS);

        while ($day->lte($date)) {
            if ($this->matchesPattern($day)) {
                $count++;
            }
            if ($day->gte($stop)) {
                return PHP_INT_MAX;
            }
            $day = $day->addDay();
        }

        return $count;
    }

    /**
     * A short phrase for lists, e.g. "Weekly on Mon, Wed" or "Monthly, 2nd Friday".
     */
    public function summary(): string
    {
        if ($this->isSpecial()) {
            return $this->game_id === null ? 'No game that day' : 'Once';
        }
        if (! $this->recurring) {
            return 'Once';
        }

        $text = match ($this->cadence) {
            self::DAILY => 'Daily',
            self::WEEKLY => 'Weekly on '.collect($this->weekdayList())
                ->map(fn (int $day): string => substr(self::WEEKDAYS[$day], 0, 3))->implode(', '),
            default => $this->month_nth !== null
                ? 'Monthly, '.strtolower(self::NTH[$this->month_nth]).' '.self::WEEKDAYS[$this->month_weekday ?? $this->startDay()->isoWeekday()]
                : 'Monthly on day '.($this->month_day ?? $this->startDay()->day),
        };

        return $this->occurrences !== null ? "{$text}, {$this->occurrences} times" : $text;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('schedule')
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
