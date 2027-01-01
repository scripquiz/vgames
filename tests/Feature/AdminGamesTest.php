<?php

use App\Enums\GamePermission;
use App\Enums\PracticeAvailability;
use App\Enums\Role;
use App\Filament\Pages\Settings;
use App\Filament\Resources\Games\Pages\EditGame;
use App\Filament\Resources\Games\Pages\ListGames;
use App\Filament\Resources\Rounds\Pages\ListRounds;
use App\Filament\Resources\ScheduleEntries\Pages\ListScheduleEntries;
use App\Filament\Resources\Scores\Pages\ListScores;
use App\Filament\Resources\Scores\ScoreResource;
use App\Models\Game;
use App\Models\GameAdmin;
use App\Models\Round;
use App\Models\RoundResult;
use App\Models\ScheduleEntry;
use App\Models\Score;
use App\Models\Setting;
use App\Models\User;
use App\Services\RoundRanker;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(fn () => Filament::setCurrentPanel(Filament::getPanel('admin')));

function grantGame(User $user, Game $game, GamePermission ...$permissions): void
{
    GameAdmin::query()->create([
        'user_id' => $user->id,
        'game_id' => $game->id,
        'permissions' => array_map(fn (GamePermission $p) => $p->value, $permissions),
    ]);
}

it('renders the game screens for a super admin', function (string $page) {
    $this->actingAs(adminUser(Role::SuperAdmin));

    Livewire::test($page)->assertOk();
})->with([
    ListGames::class,
    ListScheduleEntries::class,
    ListRounds::class,
    ListScores::class,
]);

it('shows a game admin only the scores of their own games', function () {
    $admin = adminUser();
    $mine = Game::factory()->create();
    $theirs = Game::factory()->create();
    grantGame($admin, $mine, GamePermission::Entries);

    $myScore = Score::factory()->for(Round::factory()->for($mine))->create();
    $otherScore = Score::factory()->for(Round::factory()->for($theirs))->create();

    $this->actingAs($admin);

    Livewire::test(ListScores::class)
        ->assertCanSeeTableRecords([$myScore])
        ->assertCanNotSeeTableRecords([$otherScore]);
});

it('filters scores by game and round', function () {
    $this->actingAs(adminUser(Role::SuperAdmin));

    $game = Game::factory()->create();
    $roundA = Round::factory()->for($game)->create();
    $roundB = Round::factory()->for($game)->create();
    $inA = Score::factory()->for($roundA)->create();
    $inB = Score::factory()->for($roundB)->create();
    $otherGame = Score::factory()->for(Round::factory())->create();

    Livewire::test(ListScores::class)
        ->filterTable('game_round', ['game' => $game->id])
        ->assertCanSeeTableRecords([$inA, $inB])
        ->assertCanNotSeeTableRecords([$otherGame])
        ->filterTable('game_round', ['game' => $game->id, 'round' => $roundB->id])
        ->assertCanSeeTableRecords([$inB])
        ->assertCanNotSeeTableRecords([$inA, $otherGame]);
});

it('shows only schedule entries of active games until the toggle is switched off', function () {
    $this->actingAs(adminUser(Role::SuperAdmin));

    $running = ScheduleEntry::factory()->create();
    $noGame = ScheduleEntry::factory()->special('2030-01-01')->create();
    $paused = ScheduleEntry::factory()->create(['active' => false]);
    $gameOff = ScheduleEntry::factory()->for(Game::factory()->state(['active' => false]))->create();
    $gameRetired = ScheduleEntry::factory()->for(Game::factory()->state(['retired' => true]))->create();

    Livewire::test(ListScheduleEntries::class)
        ->assertCanSeeTableRecords([$running, $noGame])
        ->assertCanNotSeeTableRecords([$paused, $gameOff, $gameRetired])
        ->filterTable('active_games', false)
        ->assertCanSeeTableRecords([$running, $noGame, $paused, $gameOff, $gameRetired]);
});

it('only offers rounds of games the admin may moderate', function () {
    $admin = adminUser();
    $mine = Game::factory()->create();
    $theirs = Game::factory()->create();
    grantGame($admin, $mine, GamePermission::Entries);
    $myRound = Round::factory()->for($mine)->create();
    $theirRound = Round::factory()->for($theirs)->create();

    $this->actingAs($admin);

    $options = ScoreResource::roundOptions($mine->id, 'UTC');

    expect(array_keys($options))->toBe([$myRound->id])
        ->and(ScoreResource::roundOptions($theirs->id, 'UTC'))->toBe([])
        ->and(ScoreResource::roundOptions(null, 'UTC'))->toBe([])
        ->and($theirRound->id)->not->toBeIn(array_keys($options));
});

it('searches scores by flag reason', function () {
    $this->actingAs(adminUser(Role::SuperAdmin));

    $flagged = Score::factory()->create(['flagged' => true, 'flag_reason' => 'Suspected bot']);
    $clean = Score::factory()->create();

    Livewire::test(ListScores::class)
        ->searchTable('Suspected bot')
        ->assertCanSeeTableRecords([$flagged])
        ->assertCanNotSeeTableRecords([$clean]);
});

it('hides moderation from an admin with reports-only rights', function () {
    $admin = adminUser();
    $game = Game::factory()->create();
    grantGame($admin, $game, GamePermission::Reports);
    $round = Round::factory()->for($game)->ended()->create();

    $this->actingAs($admin);

    Livewire::test(ListRounds::class)
        ->assertCanSeeTableRecords([$round])
        ->assertActionHidden(TestAction::make('finalize')->table($round));

    expect($admin->can('update', Score::factory()->for($round)->create()))->toBeFalse();
});

it('re-ranks a finalized round when a score is flagged', function () {
    $admin = adminUser();
    $game = Game::factory()->create();
    grantGame($admin, $game, GamePermission::Entries);

    $round = Round::factory()->for($game)->ended()->create();
    $cheat = Score::factory()->for($round)->create(['score' => 999]);
    $honest = Score::factory()->for($round)->create(['score' => 10]);
    app(RoundRanker::class)->finalize($round);

    $this->actingAs($admin);

    Livewire::test(ListScores::class)
        ->callAction(TestAction::make('flag')->table($cheat), data: ['flag_reason' => 'Impossible score'])
        ->assertHasNoFormErrors();

    expect($cheat->fresh()->flagged)->toBeTrue()
        ->and(RoundResult::query()->where('round_id', $round->id)->pluck('user_id')->all())->toBe([$honest->user_id]);
});

it('re-ranks a finalized round when a score is edited', function () {
    $this->actingAs(adminUser(Role::SuperAdmin));

    $round = Round::factory()->ended()->create();
    $a = Score::factory()->for($round)->create(['score' => 50]);
    $b = Score::factory()->for($round)->create(['score' => 10]);
    app(RoundRanker::class)->finalize($round);

    Livewire::test(ListScores::class)
        ->callAction(TestAction::make('edit')->table($b), data: ['score' => 100, 'duration_ms' => 1000])
        ->assertHasNoFormErrors();

    expect(RoundResult::query()->where('round_id', $round->id)->orderBy('rank')->pluck('user_id')->all())
        ->toBe([$b->user_id, $a->user_id]);
});

it('finalizes and recalculates rounds from the round list', function () {
    $admin = adminUser();
    $game = Game::factory()->create();
    grantGame($admin, $game, GamePermission::Entries);
    $round = Round::factory()->for($game)->ended()->create();
    Score::factory()->for($round)->create();

    $this->actingAs($admin);

    Livewire::test(ListRounds::class)
        ->assertActionHidden(TestAction::make('recalculate')->table($round))
        ->callAction(TestAction::make('finalize')->table($round));

    expect($round->fresh()->finalized_at)->not->toBeNull()
        ->and(RoundResult::query()->where('round_id', $round->id)->count())->toBe(1);

    Livewire::test(ListRounds::class)
        ->assertActionHidden(TestAction::make('finalize')->table($round->fresh()))
        ->callAction(TestAction::make('recalculate')->table($round->fresh()));
});

it('lets only a super admin open the settings page', function () {
    $this->actingAs(adminUser());
    expect(Settings::canAccess())->toBeFalse();

    $this->actingAs(User::factory()->approved()->create()->assignRole(Role::SuperAdmin->value));
    expect(Settings::canAccess())->toBeTrue();
});

it('saves the rank points', function () {
    $this->actingAs(adminUser(Role::SuperAdmin));

    Livewire::test(Settings::class)
        ->fillForm(['rank_points' => '50, 30 ,10', 'rank_points_other' => 2])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Setting::rankPoints())->toBe([50, 30, 10])
        ->and(Setting::rankPointsOther())->toBe(2);
});

it('rejects badly formatted rank points', function () {
    $this->actingAs(adminUser(Role::SuperAdmin));

    Livewire::test(Settings::class)
        ->fillForm(['rank_points' => '50, abc', 'rank_points_other' => 2])
        ->call('save')
        ->assertHasFormErrors(['rank_points' => 'regex']);
});

it('saves the rules text and logs the settings change', function () {
    $admin = adminUser(Role::SuperAdmin);
    $this->actingAs($admin);

    Livewire::test(Settings::class)
        ->fillForm(['rules' => "  Play fair.\n\nHave fun.  "])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Setting::get('rules'))->toBe("Play fair.\n\nHave fun.");

    $log = Activity::query()->where('log_name', 'settings')->sole();
    expect($log->causer_id)->toBe($admin->id)
        ->and($log->properties['attributes'])->toBe(['rules' => "Play fair.\n\nHave fun."]);
});

it('re-adds only the missing built-in games and leaves existing ones untouched', function () {
    $this->actingAs(adminUser(Role::SuperAdmin));

    $this->seed(GamesSeeder::class);
    Game::query()->where('slug', 'name-search')->delete();
    Game::query()->where('slug', 'word-search')->update(['attempts_per_round' => 3]);

    Livewire::test(ListGames::class)
        ->callAction('addMissingGames')
        ->assertNotified();

    expect(Game::query()->where('slug', 'name-search')->exists())->toBeTrue()
        ->and(Game::query()->count())->toBe(count(Database\Seeders\GamesSeeder::definitions()))
        ->and(Game::query()->where('slug', 'word-search')->value('attempts_per_round'))->toBe(3);
});

it('saves maintenance mode with a message', function () {
    $this->actingAs(adminUser(Role::SuperAdmin));

    Livewire::test(Settings::class)
        ->fillForm(['maintenance_enabled' => true, 'maintenance_message' => '  Back at 5pm.  '])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Setting::get('maintenance_enabled'))->toBeTrue()
        ->and(Setting::get('maintenance_message'))->toBe('Back at 5pm.');
});

it('shows the maintenance page to visitors but not to admins or the admin panel', function () {
    Setting::set('maintenance_enabled', true);
    Setting::set('maintenance_message', 'Back at 5pm.');

    $this->get('/rules')->assertStatus(503)->assertSee('Back at 5pm.');

    Setting::set('maintenance_message', '');
    $this->get('/rules')->assertStatus(503)->assertSee('down for a little maintenance');

    $this->get('/admin/login')->assertOk();

    $this->actingAs(adminUser(Role::SuperAdmin))->get('/rules')->assertOk();
});

it('serves the site normally when maintenance mode is off', function () {
    Setting::set('maintenance_enabled', false);

    $this->get('/rules')->assertOk();
});

it('forces Practice off for a game that only runs in Live rounds', function () {
    $game = Game::factory()->create(['slug' => 'tamil-quiz', 'practice_availability' => 'always']);

    expect($game->fresh()->practice_availability)->toBe(PracticeAvailability::Off);

    $game->update(['practice_availability' => PracticeAvailability::AfterRound]);

    expect($game->fresh()->practice_availability)->toBe(PracticeAvailability::Off);
});

it('leaves Practice alone for a game that has a practice mode', function (string $slug) {
    $game = Game::factory()->create(['slug' => $slug, 'practice_availability' => 'always']);

    expect($game->fresh()->practice_availability)->toBe(PracticeAvailability::Always);
})->with(['flip-and-pair', 'book-swipe', 'book-tap', 'book-order', 'book-order-english', 'wordle']);

it('lets an admin keep a game out of the overall leaderboard', function () {
    $this->actingAs(adminUser(Role::SuperAdmin));
    $game = Game::factory()->create(['name' => 'Separate Game']);

    Livewire::test(EditGame::class, ['record' => $game->getRouteKey()])
        ->fillForm(['counts_towards_overall' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($game->fresh()->counts_towards_overall)->toBeFalse();
    $this->get(route('leaderboards.index'))->assertSee('Not included here (separate leaderboard): Separate Game');
});
