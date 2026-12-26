<?php

use App\Games\Verifiers\SlidePuzzleVerifier;
use App\Games\Verifiers\WordleVerifier;
use App\Games\Verifiers\WordSearchVerifier;
use App\Models\Game;
use App\Models\PlaySession;
use App\Models\Round;
use App\Models\ScheduleEntry;
use App\Models\SlidePicture;
use App\Services\RoundScheduler;
use Carbon\CarbonImmutable;

/** Monday 7 Dec 2026, 10:00 IST. */
function scheduleNow(): CarbonImmutable
{
    return CarbonImmutable::parse('2026-12-07 10:00', 'Asia/Kolkata');
}

function slotEveryDay(Game $game, string $start = '18:00', int $minutes = 1440): ScheduleEntry
{
    return ScheduleEntry::factory()->create([
        'game_id' => $game->id,
        'start_time' => $start,
        'duration_minutes' => $minutes,
    ]);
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

it('runs a once entry alongside the daily game', function () {
    slotEveryDay(Game::factory()->create());
    $special = Game::factory()->create();
    ScheduleEntry::factory()->special('2026-12-08', $special)->create(['start_time' => '20:00', 'duration_minutes' => 60]);

    app(RoundScheduler::class)->generate(scheduleNow(), 2);

    $rounds = Round::query()->whereDate('play_date', '2026-12-08')->get();
    expect($rounds)->toHaveCount(2);
    $round = $rounds->firstWhere('game_id', $special->id);
    expect($round)->not->toBeNull()
        ->and($round->starts_at->utc()->format('H:i'))->toBe('14:30')
        ->and($round->starts_at->diffInMinutes($round->ends_at))->toEqual(60);
});

it('skips a date whose override has no game', function () {
    slotEveryDay(Game::factory()->create());
    ScheduleEntry::factory()->special('2026-12-08')->create();

    app(RoundScheduler::class)->generate(scheduleNow(), 2);

    expect(roundOn('2026-12-08'))->toBeNull()
        ->and(Round::query()->count())->toBe(2);
});

it('removes and moves future rounds when the schedule changes', function () {
    $game = Game::factory()->create();
    $entry = slotEveryDay($game);
    app(RoundScheduler::class)->generate(scheduleNow(), 2);

    ScheduleEntry::factory()->special('2026-12-08')->create();
    $entry->update(['start_time' => '19:00']);

    $stats = app(RoundScheduler::class)->generate(scheduleNow(), 2);

    expect($stats)->toBe(['created' => 0, 'updated' => 2, 'removed' => 1])
        ->and(roundOn('2026-12-09')->starts_at->utc()->format('H:i'))->toBe('13:30');
});

it('never changes a round that has started or been played', function () {
    $game = Game::factory()->create();
    slotEveryDay($game);
    app(RoundScheduler::class)->generate(scheduleNow(), 1);

    $played = roundOn('2026-12-08');
    PlaySession::query()->create(['round_id' => $played->id, 'token_hash' => hash('sha256', 'x'), 'started_at' => now(),
        'ip_hash' => hash('sha256', 'ip'), 'user_agent_hash' => hash('sha256', 'ua')]);

    ScheduleEntry::query()->update(['start_time' => '21:00']);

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

it('runs several games on one day, even the same game twice and overlapping', function () {
    $game = Game::factory()->create();
    $other = Game::factory()->create();
    slotEveryDay($game, '18:00');
    slotEveryDay($game, '20:00', 60);
    slotEveryDay($other, '18:30');

    $stats = app(RoundScheduler::class)->generate(scheduleNow(), 0);

    expect($stats['created'])->toBe(3)
        ->and(Round::query()->where('game_id', $game->id)->count())->toBe(2);

    expect(app(RoundScheduler::class)->generate(scheduleNow(), 0))->toBe(['created' => 0, 'updated' => 0, 'removed' => 0]);
});

it('skips retired games and inactive entries', function () {
    $retired = Game::factory()->create(['retired' => true]);
    slotEveryDay($retired);
    ScheduleEntry::factory()->create(['game_id' => Game::factory()->create()->id, 'active' => false]);

    app(RoundScheduler::class)->generate(scheduleNow(), 1);

    expect(Round::query()->count())->toBe(0);
});

it('generates from the artisan command', function () {
    slotEveryDay(Game::factory()->create());

    $this->artisan('rounds:generate', ['--days' => 3])
        ->expectsOutput('Rounds: 4 created, 0 updated, 0 removed.')
        ->assertSuccessful();
});

// Puzzle cycle

function wordSearchSlot(): Game
{
    $game = Game::factory()->create(['verifier' => WordSearchVerifier::class]);
    slotEveryDay($game);

    return $game;
}

function livePuzzles(): array
{
    return (new WordSearchVerifier)->livePuzzleIds();
}

/** @return list<int|null> */
function pickedPuzzles(): array
{
    return Round::query()->orderBy('play_date')->pluck('puzzle_id')->all();
}

it('uses every live puzzle once before any repeats', function () {
    wordSearchSlot();
    $ids = livePuzzles();
    $n = count($ids);

    app(RoundScheduler::class)->generate(scheduleNow(), 2 * $n - 1);
    $picked = pickedPuzzles();
    $first = array_slice($picked, 0, $n);
    $second = array_slice($picked, $n, $n);

    expect($picked)->toHaveCount(2 * $n)
        ->and($first)->toEqualCanonicalizing($ids)
        ->and($second)->toEqualCanonicalizing($ids)
        ->and($second[0])->not->toBe($first[$n - 1]);
});

it('keeps the picked puzzles when it runs again', function () {
    wordSearchSlot();
    app(RoundScheduler::class)->generate(scheduleNow(), 5);
    $picked = pickedPuzzles();

    $result = app(RoundScheduler::class)->generate(scheduleNow(), 5);

    expect($result['updated'])->toBe(0)->and(pickedPuzzles())->toBe($picked);
});

it('gives an unplayed round without a puzzle one, avoiding used ones', function () {
    wordSearchSlot();
    app(RoundScheduler::class)->generate(scheduleNow(), 3);
    $round = roundOn('2026-12-09');
    $round->update(['puzzle_id' => null]);

    app(RoundScheduler::class)->generate(scheduleNow(), 3);
    $picked = pickedPuzzles();

    expect($round->fresh()->puzzle_id)->toBeIn(livePuzzles())
        ->and(array_unique($picked))->toHaveCount(4);
});

it('replaces a puzzle that is no longer live', function () {
    wordSearchSlot();
    app(RoundScheduler::class)->generate(scheduleNow(), 1);
    $round = roundOn('2026-12-08');
    $round->update(['puzzle_id' => 999999]);

    app(RoundScheduler::class)->generate(scheduleNow(), 1);

    expect($round->fresh()->puzzle_id)->toBeIn(livePuzzles());
});

it('leaves a played round alone', function () {
    wordSearchSlot();
    app(RoundScheduler::class)->generate(scheduleNow(), 1);
    $round = roundOn('2026-12-08');
    $round->update(['puzzle_id' => null]);
    PlaySession::query()->create(['round_id' => $round->id, 'token_hash' => hash('sha256', 'y'), 'started_at' => now(),
        'ip_hash' => hash('sha256', 'ip'), 'user_agent_hash' => hash('sha256', 'ua')]);

    app(RoundScheduler::class)->generate(scheduleNow(), 1);

    expect($round->fresh()->puzzle_id)->toBeNull();
});

it('gives Bible Wordle rounds different words until the list runs out', function () {
    slotEveryDay(Game::factory()->create(['verifier' => WordleVerifier::class]));

    app(RoundScheduler::class)->generate(scheduleNow(), 29);
    $words = Round::query()->orderBy('play_date')->get()
        ->map(fn (Round $round): string => (new WordleVerifier)->answerFor((string) $round->seed, $round->puzzle_id));

    expect($words)->toHaveCount(30)->and($words->unique())->toHaveCount(30);
});

it('sets no puzzle for a game without a puzzle list', function () {
    slotEveryDay(Game::factory()->create());

    app(RoundScheduler::class)->generate(scheduleNow(), 1);

    expect(pickedPuzzles())->toBe([null, null]);
});

it('gives Slide Puzzle rounds active pictures without repeats', function () {
    $pictures = SlidePicture::factory()->count(3)->create()->pluck('id')->all();
    SlidePicture::factory()->inactive()->create();
    slotEveryDay(Game::factory()->create(['slug' => 'slide-puzzle', 'verifier' => SlidePuzzleVerifier::class]));

    app(RoundScheduler::class)->generate(scheduleNow(), 2);

    expect(pickedPuzzles())->toEqualCanonicalizing($pictures);
});

it('uses the picture chosen on the schedule entry', function () {
    $pictures = SlidePicture::factory()->count(3)->create();
    $game = Game::factory()->create(['slug' => 'slide-puzzle', 'verifier' => SlidePuzzleVerifier::class]);
    slotEveryDay($game)->update(['slide_picture_id' => $pictures[1]->id]);

    app(RoundScheduler::class)->generate(scheduleNow(), 2);

    expect(pickedPuzzles())->toBe(array_fill(0, 3, $pictures[1]->id));
});
