<?php

use App\Models\Game;
use App\Models\PlaySession;
use App\Models\Round;
use App\Models\ScheduleOverride;
use App\Models\ScheduleSlot;
use App\Services\RoundScheduler;
use Carbon\CarbonImmutable;

/** Monday 7 Dec 2026, 10:00 IST. */
function scheduleNow(): CarbonImmutable
{
    return CarbonImmutable::parse('2026-12-07 10:00', 'Asia/Kolkata');
}

function slotEveryDay(Game $game, string $start = '18:00', int $minutes = 1440): void
{
    foreach (range(1, 7) as $weekday) {
        ScheduleSlot::query()->create([
            'weekday' => $weekday,
            'game_id' => $game->id,
            'start_time' => $start,
            'duration_minutes' => $minutes,
        ]);
    }
}

function roundOn(string $date): ?Round
{
    return Round::query()->whereDate('play_date', $date)->first();
}

beforeEach(fn () => $this->travelTo(scheduleNow()));

it('creates a round per day from the weekday slots', function () {
    slotEveryDay(Game::factory()->create());

    $stats = app(RoundScheduler::class)->generate(scheduleNow(), 6);

    expect($stats)->toBe(['created' => 7, 'updated' => 0, 'removed' => 0])
        ->and(Round::query()->count())->toBe(7);
});

it('stores 18:00 IST as 12:30 UTC and goes live exactly at the start', function () {
    slotEveryDay(Game::factory()->create());
    app(RoundScheduler::class)->generate(scheduleNow(), 0);

    $round = roundOn('2026-12-07');
    expect($round->starts_at->utc()->format('Y-m-d H:i'))->toBe('2026-12-07 12:30')
        ->and($round->ends_at->utc()->format('Y-m-d H:i'))->toBe('2026-12-08 12:30');

    $justBefore = CarbonImmutable::parse('2026-12-07 17:59:59', 'Asia/Kolkata');
    $atStart = CarbonImmutable::parse('2026-12-07 18:00:00', 'Asia/Kolkata');
    expect(Round::query()->liveAt($justBefore)->exists())->toBeFalse()
        ->and(Round::query()->liveAt($atStart)->exists())->toBeTrue();
});

it('lets a date override replace the slot', function () {
    slotEveryDay(Game::factory()->create());
    $special = Game::factory()->create();
    ScheduleOverride::query()->create(['date' => '2026-12-08', 'game_id' => $special->id, 'start_time' => '20:00', 'duration_minutes' => 60]);

    app(RoundScheduler::class)->generate(scheduleNow(), 2);

    $round = roundOn('2026-12-08');
    expect($round->game_id)->toBe($special->id)
        ->and($round->starts_at->utc()->format('H:i'))->toBe('14:30')
        ->and($round->starts_at->diffInMinutes($round->ends_at))->toEqual(60);
});

it('skips a date whose override has no game', function () {
    slotEveryDay(Game::factory()->create());
    ScheduleOverride::query()->create(['date' => '2026-12-08', 'game_id' => null]);

    app(RoundScheduler::class)->generate(scheduleNow(), 2);

    expect(roundOn('2026-12-08'))->toBeNull()
        ->and(Round::query()->count())->toBe(2);
});

it('removes and moves future rounds when the schedule changes', function () {
    $game = Game::factory()->create();
    slotEveryDay($game);
    app(RoundScheduler::class)->generate(scheduleNow(), 2);

    ScheduleOverride::query()->create(['date' => '2026-12-08', 'game_id' => null]);
    ScheduleSlot::query()->where('weekday', 3)->update(['start_time' => '19:00']);

    $stats = app(RoundScheduler::class)->generate(scheduleNow(), 2);

    expect($stats)->toBe(['created' => 0, 'updated' => 1, 'removed' => 1])
        ->and(roundOn('2026-12-09')->starts_at->utc()->format('H:i'))->toBe('13:30');
});

it('never changes a round that has started or been played', function () {
    $game = Game::factory()->create();
    slotEveryDay($game);
    app(RoundScheduler::class)->generate(scheduleNow(), 1);

    $played = roundOn('2026-12-08');
    PlaySession::query()->create(['round_id' => $played->id, 'token_hash' => hash('sha256', 'x'), 'started_at' => now(),
        'ip_hash' => hash('sha256', 'ip'), 'user_agent_hash' => hash('sha256', 'ua')]);

    ScheduleSlot::query()->update(['start_time' => '21:00']);

    // Later the same evening the 7 Dec round has started.
    $later = CarbonImmutable::parse('2026-12-07 19:00', 'Asia/Kolkata');
    $this->travelTo($later);
    app(RoundScheduler::class)->generate($later, 1);

    expect(roundOn('2026-12-07')->starts_at->utc()->format('H:i'))->toBe('12:30')
        ->and(roundOn('2026-12-08')->starts_at->utc()->format('H:i'))->toBe('12:30');
});

it('keeps each leaderboard up until the game next round starts', function () {
    slotEveryDay(Game::factory()->create());
    app(RoundScheduler::class)->generate(scheduleNow(), 2);

    $first = roundOn('2026-12-07');
    $second = roundOn('2026-12-08');

    expect($first->leaderboard_until->equalTo($second->starts_at))->toBeTrue()
        ->and(roundOn('2026-12-09')->leaderboard_until)->toBeNull();
});

it('generates from the artisan command', function () {
    slotEveryDay(Game::factory()->create());

    $this->artisan('rounds:generate', ['--days' => 3])
        ->expectsOutput('Rounds: 4 created, 0 updated, 0 removed.')
        ->assertSuccessful();
});
