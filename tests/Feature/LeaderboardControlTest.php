<?php

use App\Enums\GamePermission;
use App\Enums\OverallPeriod;
use App\Enums\Role;
use App\Enums\RoundStatus;
use App\Filament\Resources\Rounds\Pages\ListRounds;
use App\Filament\Resources\Scores\Pages\ListScores;
use App\Models\Game;
use App\Models\GameAdmin;
use App\Models\OverallArchive;
use App\Models\PlaySession;
use App\Models\Round;
use App\Models\RoundResult;
use App\Models\Score;
use App\Models\User;
use App\Services\RoundRanker;
use App\Support\PlayAttempts;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/** A finalized round with one approved player's score. */
function rankedRound(?User $player = null, ?Game $game = null): Round
{
    $round = Round::factory()->ended()->for($game ?? Game::factory())->create();
    Score::factory()->for($round)->for($player ?? User::factory()->approved())->create();
    app(RoundRanker::class)->finalize($round);

    return $round->refresh();
}

function resultCount(Round $round): int
{
    return RoundResult::query()->where('round_id', $round->id)->count();
}

function overallPoints(User $user): int
{
    return (int) OverallArchive::query()->where('user_id', $user->id)->where('period_type', OverallPeriod::All->value)->sum('points');
}

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00', 'Asia/Kolkata'));
});

test('reset removes every entry of one round and keeps the round and other rounds', function () {
    $player = User::factory()->approved()->create();
    $round = rankedRound($player);
    $other = rankedRound($player);
    $before = overallPoints($player);
    $points = (int) RoundResult::query()->where('round_id', $round->id)->sum('overall_points');
    expect($points)->toBeGreaterThan(0);

    $this->actingAs(adminUser(Role::SuperAdmin));
    Livewire::test(ListRounds::class)
        ->callTableAction('resetLeaderboard', $round)
        ->assertHasNoTableActionErrors();

    expect($round->fresh())->not->toBeNull()
        ->and(resultCount($round))->toBe(0)
        ->and(Score::query()->where('round_id', $round->id)->count())->toBe(0)
        ->and(PlaySession::query()->where('round_id', $round->id)->count())->toBe(0)
        ->and(resultCount($other))->toBe(1)
        ->and(overallPoints($player))->toBe($before - $points);

    $log = Activity::query()->where('description', 'Leaderboard reset')->sole();
    expect($log->properties['entries'])->toBe(1)
        ->and($log->properties['round_ids'])->toBe([$round->id])
        ->and($log->causer_id)->toBe(auth()->id());
});

test('resetting a live round gives players their attempts back', function () {
    $player = User::factory()->approved()->create();
    $round = Round::factory()->for(Game::factory()->state(['attempts_per_round' => 1]))->create();
    Score::factory()->for($round)->for($player)->create();
    expect(PlayAttempts::left($round, $round->game, $player))->toBe(0);

    $this->actingAs(adminUser(Role::SuperAdmin));
    Livewire::test(ListRounds::class)->callTableAction('resetLeaderboard', $round);

    expect(PlayAttempts::left($round, $round->game, $player))->toBe(1);
});

test('a hidden round stops counting until it is restored', function () {
    $player = User::factory()->approved()->create();
    $round = rankedRound($player);
    $before = overallPoints($player);
    $this->actingAs(adminUser(Role::SuperAdmin));

    Livewire::test(ListRounds::class)->callTableAction('hideFromLeaderboards', $round);
    app(RoundRanker::class)->recalculate($round->refresh());

    expect(resultCount($round))->toBe(0)
        ->and(overallPoints($player))->toBe(0)
        ->and(Score::query()->where('round_id', $round->id)->count())->toBe(1);

    Livewire::test(ListRounds::class)->callTableAction('restoreToLeaderboards', $round);

    expect($round->refresh()->hidden_at)->toBeNull()
        ->and(resultCount($round))->toBe(1)
        ->and(overallPoints($player))->toBe($before);
});

test('a live round hidden before it ends is finalized without results', function () {
    $round = Round::factory()->create();
    Score::factory()->for($round)->create();
    $this->actingAs(adminUser(Role::SuperAdmin));
    Livewire::test(ListRounds::class)->callTableAction('hideFromLeaderboards', $round);

    $this->travelTo($round->ends_at->addMinute());
    app(RoundRanker::class)->finalizeDue();

    expect($round->refresh()->finalized_at)->not->toBeNull()
        ->and(resultCount($round))->toBe(0);
});

test('several rounds can be hidden, restored and reset together', function () {
    $rounds = collect([rankedRound(), rankedRound()]);
    $untouched = rankedRound();
    $this->actingAs(adminUser(Role::SuperAdmin));

    Livewire::test(ListRounds::class)->callTableBulkAction('bulkHide', $rounds);
    expect($rounds->sum(fn (Round $round) => resultCount($round)))->toBe(0);

    Livewire::test(ListRounds::class)->callTableBulkAction('bulkRestore', $rounds);
    expect($rounds->sum(fn (Round $round) => resultCount($round)))->toBe(2);

    Livewire::test(ListRounds::class)->callTableBulkAction('bulkReset', $rounds);
    expect(Score::query()->whereIn('round_id', $rounds->pluck('id'))->count())->toBe(0)
        ->and(resultCount($untouched))->toBe(1)
        ->and(Activity::query()->where('description', 'Leaderboard reset')->count())->toBe(1);
});

test('the header reset covers one game, a date range, or everything', function () {
    $game = Game::factory()->create();
    $old = rankedRound(game: $game);
    $old->update(['play_date' => '2026-11-01']);
    $recent = rankedRound(game: $game);
    $recent->update(['play_date' => '2026-12-05']);
    $other = rankedRound();
    $other->update(['play_date' => '2026-12-05']);
    $this->actingAs(adminUser(Role::SuperAdmin));

    Livewire::test(ListRounds::class)
        ->callAction('resetLeaderboards', data: [
            'game' => $game->id, 'from' => '2026-12-01', 'until' => '2026-12-05', 'confirm' => 'RESET',
        ])
        ->assertHasNoActionErrors();
    expect([resultCount($old), resultCount($recent), resultCount($other)])->toBe([1, 0, 1]);

    Livewire::test(ListRounds::class)
        ->callAction('resetLeaderboards', data: ['game' => $game->id, 'confirm' => 'RESET'])
        ->assertHasNoActionErrors();
    expect([resultCount($old), resultCount($other)])->toBe([0, 1]);

    Livewire::test(ListRounds::class)
        ->callAction('resetLeaderboards', data: ['game' => 'all', 'confirm' => 'RESET'])
        ->assertHasNoActionErrors();
    expect(Score::query()->count())->toBe(0)
        ->and(Round::query()->count())->toBe(3);
});

test('the header reset does nothing unless RESET is typed', function (string $typed) {
    $round = rankedRound();
    $this->actingAs(adminUser(Role::SuperAdmin));

    Livewire::test(ListRounds::class)
        ->callAction('resetLeaderboards', data: ['game' => 'all', 'confirm' => $typed])
        ->assertHasActionErrors(['confirm']);

    expect(resultCount($round))->toBe(1);
})->with(['', 'reset', 'yes']);

test('an entries admin gets none of the leaderboard controls', function () {
    $round = rankedRound();
    $admin = adminUser(Role::Admin);
    GameAdmin::query()->create([
        'user_id' => $admin->id,
        'game_id' => $round->game_id,
        'permissions' => [GamePermission::Entries->value],
    ]);
    $this->actingAs($admin);

    Livewire::test(ListRounds::class)
        ->assertCanSeeTableRecords([$round])
        ->assertActionHidden('resetLeaderboards')
        ->assertTableActionHidden('resetLeaderboard', $round)
        ->assertTableActionHidden('hideFromLeaderboards', $round)
        ->assertTableActionHidden('restoreToLeaderboards', $round)
        ->assertTableBulkActionHidden('bulkHide')
        ->assertTableBulkActionHidden('bulkRestore')
        ->assertTableBulkActionHidden('bulkReset');

    Livewire::test(ListScores::class)
        ->assertCanSeeTableRecords($round->scores)
        ->assertTableBulkActionHidden('bulkFlag')
        ->assertTableBulkActionHidden('bulkUnflag')
        ->assertTableBulkActionHidden('bulkDelete');
});

test('rounds can be filtered by status, play date and leaderboard visibility', function () {
    $live = Round::factory()->create(['play_date' => '2026-12-07']);
    $upcoming = Round::factory()->upcoming()->create(['play_date' => '2026-12-08']);
    $ended = Round::factory()->ended()->create(['play_date' => '2026-12-06']);
    $finalized = rankedRound();
    $finalized->update(['play_date' => '2026-12-01', 'hidden_at' => now()]);
    $all = collect([$live, $upcoming, $ended, $finalized]);
    $this->actingAs(adminUser(Role::SuperAdmin));

    foreach ([
        [RoundStatus::Live, $live], [RoundStatus::Scheduled, $upcoming],
        [RoundStatus::Ended, $ended], [RoundStatus::Finalized, $finalized],
    ] as [$state, $match]) {
        Livewire::test(ListRounds::class)
            ->filterTable('state', $state->value)
            ->assertCanSeeTableRecords([$match])
            ->assertCanNotSeeTableRecords($all->except($all->search($match)));
    }

    Livewire::test(ListRounds::class)
        ->filterTable('play_date', ['from' => '2026-12-06', 'until' => '2026-12-07'])
        ->assertCanSeeTableRecords([$live, $ended])
        ->assertCanNotSeeTableRecords([$upcoming, $finalized]);

    Livewire::test(ListRounds::class)
        ->filterTable('hidden_at', true)
        ->assertCanSeeTableRecords([$finalized])
        ->assertCanNotSeeTableRecords([$live, $upcoming, $ended]);
});

test('several scores can be flagged, unflagged and deleted, and the round is ranked again', function () {
    $round = Round::factory()->ended()->create();
    $scores = Score::factory()->count(3)->for($round)->create();
    app(RoundRanker::class)->finalize($round);
    $picked = $scores->take(2);
    $this->actingAs(adminUser(Role::SuperAdmin));

    Livewire::test(ListScores::class)
        ->callTableBulkAction('bulkFlag', $picked, data: ['flag_reason' => 'Cheating'])
        ->assertHasNoTableBulkActionErrors();
    expect(resultCount($round))->toBe(1)
        ->and($picked->first()->fresh()->flag_reason)->toBe('Cheating');

    Livewire::test(ListScores::class)->callTableBulkAction('bulkUnflag', $picked);
    expect(resultCount($round))->toBe(3);

    Livewire::test(ListScores::class)->callTableBulkAction('bulkDelete', $picked);
    expect(resultCount($round))->toBe(1)
        ->and(Score::query()->where('round_id', $round->id)->count())->toBe(1);
});
