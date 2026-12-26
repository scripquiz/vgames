<?php

use App\Models\ScheduleEntry;
use Carbon\CarbonImmutable;

/**
 * @param  array<string, mixed>  $attributes
 * @return list<string>
 */
function nextDatesFor(array $attributes, string $from = '2026-12-26', int $limit = 3): array
{
    $entry = new ScheduleEntry($attributes + ['recurring' => true]);

    return array_map(
        fn (CarbonImmutable $date): string => $date->toDateString(),
        $entry->nextDates(CarbonImmutable::parse($from), $limit),
    );
}

it('lists the next dates the same way occursOn decides them', function (array $attributes) {
    $entry = new ScheduleEntry($attributes + ['recurring' => true]);
    $from = CarbonImmutable::parse('2026-12-26');

    $expected = [];
    for ($day = $from; count($expected) < 4 && $day->lte($from->addDays(400)); $day = $day->addDay()) {
        if ($entry->occursOn($day)) {
            $expected[] = $day->toDateString();
        }
    }

    expect(nextDatesFor($attributes, limit: 4))->toBe($expected);
})->with([
    'daily forever' => [['cadence' => ScheduleEntry::DAILY, 'start_date' => '2025-01-01']],
    'daily, starts later' => [['cadence' => ScheduleEntry::DAILY, 'start_date' => '2027-01-10']],
    'weekly, capped and still running' => [['cadence' => ScheduleEntry::WEEKLY, 'start_date' => '2026-12-01', 'weekdays' => [2, 5], 'occurrences' => 10]],
    'monthly second Friday, capped' => [['cadence' => ScheduleEntry::MONTHLY, 'start_date' => '2026-10-01', 'month_nth' => 2, 'month_weekday' => 5, 'occurrences' => 5]],
    'monthly on the 31st' => [['cadence' => ScheduleEntry::MONTHLY, 'start_date' => '2026-01-31', 'month_day' => 31]],
    'ends soon' => [['cadence' => ScheduleEntry::DAILY, 'start_date' => '2026-12-01', 'end_date' => '2026-12-27']],
    'once in the future' => [['cadence' => ScheduleEntry::SPECIAL, 'start_date' => '2027-02-14']],
    'not repeating' => [['cadence' => ScheduleEntry::WEEKLY, 'start_date' => '2026-12-30', 'recurring' => false]],
]);

it('finds no dates quickly for an entry whose runs are used up', function () {
    $started = microtime(true);

    expect(nextDatesFor(['cadence' => ScheduleEntry::DAILY, 'start_date' => '2026-06-01', 'occurrences' => 5]))->toBe([])
        ->and(nextDatesFor(['cadence' => ScheduleEntry::SPECIAL, 'start_date' => '2026-12-10']))->toBe([])
        ->and(microtime(true) - $started)->toBeLessThan(1.0);
});
