<?php

use App\Enums\QuizClashStatus;
use App\Enums\Role;
use App\Filament\Resources\QuizClashSessions\Pages\EditQuizClashSession;
use App\Filament\Resources\QuizClashSessions\Pages\ListQuizClashSessions;
use App\Filament\Resources\QuizClashSessions\RelationManagers\PlayersRelationManager;
use App\Models\QuizClashAnswer;
use App\Models\QuizClashPlayer;
use App\Models\QuizClashSession;
use App\Models\User;
use App\Services\QuizClashLeaderboardManager;
use Database\Seeders\GamesSeeder;
use Filament\Actions\DeleteAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(now()->startOfMinute());
    Cache::flush();
    $this->seed(GamesSeeder::class);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->older = finishedClash(120, [555]);
    $this->session = finishedClash(8, [677, 643]);
});

/**
 * A finished game that started $minutesAgo, with one ranked player per score.
 *
 * @param  list<int>  $scores  Best first.
 */
function finishedClash(int $minutesAgo, array $scores): QuizClashSession
{
    $session = QuizClashSession::factory()->withQuestions()->startingAt(now()->subMinutes($minutesAgo))
        ->create(['status' => QuizClashStatus::Finished, 'finished_at' => now()]);

    foreach ($scores as $index => $score) {
        $player = QuizClashPlayer::factory()->create([
            'quiz_clash_session_id' => $session->id,
            'user_id' => User::factory()->approved()->create()->id,
            'score' => $score,
            'rank' => $index + 1,
        ]);
        QuizClashAnswer::factory()->create(['quiz_clash_player_id' => $player->id]);
    }

    return $session;
}

it('hides a leaderboard from Home and the Quiz Clash page and restores it unchanged', function () {
    $player = $this->session->players()->where('rank', 1)->sole();
    $this->actingAs($player->user);
    $before = $this->getJson(route('quiz-clash.state'))->assertOk()
        ->assertJsonPath('state', 'finished')->assertJsonPath('me.score', 677)->json('top');
    $this->get(route('home'))->assertOk()->assertSee('677');

    $this->actingAs(adminUser(Role::SuperAdmin));
    Livewire::test(ListQuizClashSessions::class)
        ->callTableAction('hideFromLeaderboards', $this->session)
        ->assertHasNoTableActionErrors();

    $this->actingAs($player->user);
    $this->getJson(route('quiz-clash.state'))->assertOk()
        ->assertJson(['revealed' => true, 'hidden' => true, 'top' => [], 'me' => null]);
    $this->get(route('home'))->assertOk()->assertDontSee('677')->assertDontSee('555');
    expect($this->session->players()->count())->toBe(2);

    $this->actingAs(adminUser(Role::SuperAdmin));
    Livewire::test(ListQuizClashSessions::class)
        ->callTableAction('restoreToLeaderboards', $this->session)
        ->assertHasNoTableActionErrors();

    $this->actingAs($player->user);
    expect($this->getJson(route('quiz-clash.state'))->assertJsonMissingPath('hidden')->json('top'))->toBe($before);
    $this->get(route('home'))->assertOk()->assertSee('677');
    expect(Activity::query()->where('description', 'Quiz Clash leaderboard hidden')->count())->toBe(1)
        ->and(Activity::query()->where('description', 'Quiz Clash leaderboard restored')->count())->toBe(1);
});

it('deletes the results but keeps the game and its questions', function () {
    $user = $this->session->players()->firstOrFail()->user;
    $this->actingAs($user)->getJson(route('quiz-clash.state'))->assertJsonCount(2, 'top');

    $admin = adminUser(Role::SuperAdmin);
    $this->actingAs($admin);
    Livewire::test(ListQuizClashSessions::class)
        ->mountTableAction('deleteResults', $this->session)
        ->assertMountedActionModalSee('permanently removes 2 player entries')
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    expect($this->session->players()->count())->toBe(0)
        ->and($this->session->answers()->count())->toBe(0)
        ->and($this->session->fresh()->status)->toBe(QuizClashStatus::Finished)
        ->and($this->session->questions()->count())->toBe(QuizClashSession::MIN_QUESTIONS)
        ->and($this->older->players()->count())->toBe(1)
        ->and($this->older->answers()->count())->toBe(1);

    $this->actingAs($user)->getJson(route('quiz-clash.state'))->assertOk()->assertJsonCount(0, 'top');
    $this->get(route('home'))->assertOk()->assertDontSee('677')->assertDontSee('555');

    $activity = Activity::query()->where('description', 'Quiz Clash results deleted')->sole();
    expect($activity->causer_id)->toBe($admin->id)
        ->and($activity->subject_id)->toBe($this->session->id)
        ->and($activity->properties['entries'])->toBe(2);
});

it('removes one entry, re-ranks the rest and clears the saved leaderboard', function () {
    $winner = $this->session->players()->where('rank', 1)->sole();
    $runnerUp = $this->session->players()->where('rank', 2)->sole();
    $this->actingAs($runnerUp->user)->getJson(route('quiz-clash.state'))->assertJsonCount(2, 'top');

    $admin = adminUser(Role::SuperAdmin);
    $this->actingAs($admin);
    Livewire::test(PlayersRelationManager::class, [
        'ownerRecord' => $this->session,
        'pageClass' => EditQuizClashSession::class,
    ])
        ->assertCanSeeTableRecords([$winner, $runnerUp])
        ->callTableAction('removeEntry', $winner)
        ->assertHasNoTableActionErrors();

    expect(QuizClashPlayer::query()->find($winner->id))->toBeNull()
        ->and(QuizClashAnswer::query()->where('quiz_clash_player_id', $winner->id)->count())->toBe(0)
        ->and($runnerUp->fresh()->rank)->toBe(1)
        ->and($this->older->players()->count())->toBe(1);

    $this->actingAs($runnerUp->user)->getJson(route('quiz-clash.state'))->assertOk()
        ->assertJsonCount(1, 'top')->assertJsonPath('me.score', 643);

    $activity = Activity::query()->where('description', 'Quiz Clash entry removed')->sole();
    expect($activity->causer_id)->toBe($admin->id)
        ->and($activity->subject_id)->toBe($this->session->id)
        ->and($activity->properties['user_id'])->toBe($winner->user_id)
        ->and($activity->properties['score'])->toBe(677);
});

it('offers entry removal only to Super Admins on finished games', function () {
    $player = $this->session->players()->firstOrFail();
    $relation = fn (QuizClashSession $session) => Livewire::test(PlayersRelationManager::class, [
        'ownerRecord' => $session,
        'pageClass' => EditQuizClashSession::class,
    ]);

    $this->actingAs(adminUser());
    $relation($this->session)->assertTableActionHidden('removeEntry', $player);

    $scheduled = QuizClashSession::factory()->create();
    $playing = QuizClashPlayer::factory()->create(['quiz_clash_session_id' => $scheduled->id]);
    $this->actingAs(adminUser(Role::SuperAdmin));
    $relation($scheduled)->assertTableActionHidden('removeEntry', $playing);

    expect(app(QuizClashLeaderboardManager::class)->removeEntry($playing))->toBeFalse()
        ->and($playing->fresh())->not->toBeNull();
});

it('applies bulk actions to finished games only', function () {
    $scheduled = QuizClashSession::factory()->create();
    $waiting = QuizClashPlayer::factory()->create(['quiz_clash_session_id' => $scheduled->id]);
    $records = [$this->older, $this->session, $scheduled];
    $this->actingAs(adminUser(Role::SuperAdmin));

    Livewire::test(ListQuizClashSessions::class)->callTableBulkAction('bulkHide', $records);
    expect($this->older->fresh()->hidden_at)->not->toBeNull()
        ->and($this->session->fresh()->hidden_at)->not->toBeNull()
        ->and($scheduled->fresh()->hidden_at)->toBeNull();

    Livewire::test(ListQuizClashSessions::class)
        ->filterTable('hidden_at', true)
        ->assertCanSeeTableRecords([$this->older, $this->session])
        ->assertCanNotSeeTableRecords([$scheduled]);

    Livewire::test(ListQuizClashSessions::class)->callTableBulkAction('bulkRestore', $records);
    expect(QuizClashSession::query()->whereNotNull('hidden_at')->count())->toBe(0);

    Livewire::test(ListQuizClashSessions::class)->callTableBulkAction('bulkDeleteResults', $records);
    expect(QuizClashPlayer::query()->pluck('id')->all())->toBe([$waiting->id])
        ->and(Activity::query()->where('description', 'Quiz Clash results deleted')->sole()->properties['games'])->toBe(2);
});

it('logs nothing when no game changes', function () {
    $scheduled = QuizClashSession::factory()->create();
    $manager = app(QuizClashLeaderboardManager::class);
    $query = QuizClashSession::query()->whereKey($scheduled->id);

    expect($manager->hide($query))->toBe(0)
        ->and($manager->restore($query))->toBe(0)
        ->and($manager->deleteResults($query))->toBe(['games' => 0, 'entries' => 0])
        ->and(Activity::query()->where('description', 'like', 'Quiz Clash%')->count())->toBe(0);
});

it('keeps these controls and game deletion away from ordinary admins, who can still edit', function () {
    $this->actingAs(adminUser());

    Livewire::test(ListQuizClashSessions::class)
        ->assertOk()
        ->assertTableActionVisible('edit', $this->session)
        ->assertTableActionVisible('duplicate', $this->session)
        ->assertTableActionHidden('hideFromLeaderboards', $this->session)
        ->assertTableActionHidden('deleteResults', $this->session)
        ->assertTableBulkActionHidden('bulkHide')
        ->assertTableBulkActionHidden('bulkRestore')
        ->assertTableBulkActionHidden('bulkDeleteResults');

    Livewire::test(EditQuizClashSession::class, ['record' => $this->session->getRouteKey()])
        ->assertOk()
        ->assertActionHidden(DeleteAction::class);

    $this->actingAs(adminUser(Role::SuperAdmin));
    Livewire::test(EditQuizClashSession::class, ['record' => $this->session->getRouteKey()])
        ->assertActionVisible(DeleteAction::class);
});

it('lists only the top 15 scores above 200 on the end screen and still shows an outside player their own row', function () {
    $session = finishedClash(7, [...range(900, 220, -40), 201, 200, 150]);
    $outsider = $session->players()->where('score', 150)->sole();

    $response = $this->actingAs($outsider->user)->getJson(route('quiz-clash.state'))->assertOk()
        ->assertJsonPath('state', 'finished')
        ->assertJsonCount(15, 'top')
        ->assertJsonPath('me.score', 150)
        ->assertJsonPath('me.rank', $outsider->rank);

    expect($response->json('top.*.rank'))->toBe(range(1, 15));
});

it('leaves a score of exactly 200 off the end screen list', function () {
    $session = finishedClash(7, [201, 200]);

    $response = $this->actingAs($session->players()->where('score', 200)->sole()->user)
        ->getJson(route('quiz-clash.state'))->assertOk()->assertJsonPath('me.score', 200);

    expect($response->json('top.*.score'))->toBe([201]);
});

it('sends an empty end screen list with the own row when nobody is above 200', function () {
    $session = finishedClash(7, [180, 120]);

    $this->actingAs($session->players()->where('score', 120)->sole()->user)
        ->getJson(route('quiz-clash.state'))->assertOk()
        ->assertJsonPath('top', [])
        ->assertJsonPath('me.rank', 2)
        ->assertJsonPath('me.score', 120);
});
