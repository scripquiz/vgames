<?php

namespace Database\Factories;

use App\Models\Game;
use App\Models\ScheduleEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ScheduleEntry>
 */
class ScheduleEntryFactory extends Factory
{
    /**
     * Define the model's default state: a daily game at the usual start time.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'game_id' => Game::factory(),
            'cadence' => ScheduleEntry::DAILY,
            'start_date' => '2020-01-01',
            'start_time' => '18:00',
            'duration_minutes' => 1440,
            'recurring' => true,
        ];
    }

    public function weekly(int ...$weekdays): static
    {
        return $this->state(['cadence' => ScheduleEntry::WEEKLY, 'weekdays' => $weekdays]);
    }

    public function monthlyOnDay(int $day): static
    {
        return $this->state(['cadence' => ScheduleEntry::MONTHLY, 'month_day' => $day]);
    }

    public function special(string $date, ?Game $game = null): static
    {
        return $this->state([
            'cadence' => ScheduleEntry::SPECIAL,
            'start_date' => $date,
            'recurring' => false,
            'game_id' => $game?->id,
        ]);
    }
}
