<?php

use App\Enums\GamePermission;
use App\Enums\Role;
use App\Filament\Resources\Rounds\Pages\ListRounds;
use App\Games\Verifiers\SlidePuzzleVerifier;
use App\Games\Verifiers\TamilQuizVerifier;
use App\Games\Verifiers\WordleVerifier;
use App\Models\Game;
use App\Models\GameAdmin;
use App\Models\PlaySession;
use App\Models\Quiz;
use App\Models\Round;
use App\Models\RoundResult;
use App\Models\ScheduleEntry;
use App\Models\Score;
use App\Models\SlidePicture;
use App\Services\RoundScheduler;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Livewire\Livewire;

function playSessionFor(Round $round): PlaySession
{
    return PlaySession::query()->create([
        'round_id' => $round->id,
        'seed' => $round->seed,
        'ip_hash' => 'x',
        'user_agent_hash' => 'x',
        'token_hash' => hash('sha256', uniqid('', true)),
        'started_at' => now(),
    ]);
}

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00', 'Asia/Kolkata'));
});

it('deletes a round with its data and keeps the game', function () {
    $this->actingAs(adminUser(Role::SuperAdmin));
    $game = Game::factory()->create();
    $round = Round::factory()->for($game)->ended()->create();
    $other = Round::factory()->for($game)->ended()->create();
    playSessionFor($round);
    $score = Score::factory()->for($round)->create();
    RoundResult::query()->create(['round_id' => $round->id, 'user_id' => $score->user_id, 'score_id' => $score->id, 'rank' => 1, 'score' => $score->score, 'duration_ms' => 1000, 'overall_points' => 10]);
    Score::factory()->for($other)->create();

    Livewire::test(ListRounds::class)->callTableAction('deleteRound', $round);

    expect(Round::query()->find($round->id))->toBeNull()
        ->and(Game::query()->find($game->id))->not->toBeNull()
        ->and(PlaySession::query()->where('round_id', $round->id)->count())->toBe(0)
        ->and(Score::query()->count())->toBe(1)
        ->and(RoundResult::query()->where('round_id', $round->id)->count())->toBe(0)
        ->and(Round::query()->find($other->id))->not->toBeNull();
});

it('hides the round actions from an admin without the entries permission', function () {
    $user = adminUser(Role::Admin);
    $game = Game::factory()->create();
    GameAdmin::query()->create(['user_id' => $user->id, 'game_id' => $game->id, 'permissions' => [GamePermission::Reports->value]]);
    $this->actingAs($user);
    $round = Round::factory()->for($game)->upcoming()->create();

    Livewire::test(ListRounds::class)
        ->assertTableActionHidden('deleteRound', $round)
        ->assertTableActionHidden('setQuiz', $round);
});

it('sets the quiz on an unplayed upcoming round and keeps it through regeneration', function () {
    $this->actingAs(adminUser(Role::SuperAdmin));
    $game = Game::factory()->create(['slug' => 'tamil-quiz', 'verifier' => TamilQuizVerifier::class]);
    $entry = ScheduleEntry::factory()->create(['game_id' => $game->id, 'start_time' => '18:00']);
    $a = Quiz::factory()->withQuestions()->create();
    $b = Quiz::factory()->withQuestions()->create();
    app(RoundScheduler::class)->generate(CarbonImmutable::now('Asia/Kolkata'), 2);
    $round = Round::query()->where('game_id', $game->id)->orderBy('starts_at')->get()->last();

    Livewire::test(ListRounds::class)
        ->callTableAction('setQuiz', $round, data: ['puzzle_id' => $b->id])
        ->assertHasNoTableActionErrors();

    expect($round->fresh()->puzzle_id)->toBe($b->id);
    app(RoundScheduler::class)->generate(CarbonImmutable::now('Asia/Kolkata'), 2);
    expect($round->fresh()->puzzle_id)->toBe($b->id);
});

it('does not offer set quiz once a round is played or started', function () {
    $this->actingAs(adminUser(Role::SuperAdmin));
    $game = Game::factory()->create(['slug' => 'tamil-quiz']);
    $played = Round::factory()->for($game)->upcoming()->create();
    playSessionFor($played);
    $started = Round::factory()->for($game)->ended()->create();

    Livewire::test(ListRounds::class)
        ->assertTableActionHidden('setQuiz', $played)
        ->assertTableActionHidden('setQuiz', $started);
});

it('sets the picture on an unplayed upcoming Slide Puzzle round', function () {
    $this->actingAs(adminUser(Role::SuperAdmin));
    $game = Game::factory()->create(['slug' => 'slide-puzzle', 'verifier' => SlidePuzzleVerifier::class]);
    $pictures = SlidePicture::factory()->count(2)->create();
    $round = Round::factory()->for($game)->upcoming()->create(['puzzle_id' => $pictures[0]->id]);

    Livewire::test(ListRounds::class)
        ->callTableAction('setPicture', $round, data: ['puzzle_id' => $pictures[1]->id])
        ->assertHasNoTableActionErrors();

    expect($round->fresh()->puzzle_id)->toBe($pictures[1]->id);
});

it('does not offer set picture once a round is played or started', function () {
    $this->actingAs(adminUser(Role::SuperAdmin));
    $game = Game::factory()->create(['slug' => 'slide-puzzle', 'verifier' => SlidePuzzleVerifier::class]);
    $played = Round::factory()->for($game)->upcoming()->create();
    playSessionFor($played);
    $started = Round::factory()->for($game)->create();

    Livewire::test(ListRounds::class)
        ->assertTableActionHidden('setPicture', $played)
        ->assertTableActionHidden('setPicture', $started);
});

it('shows a super admin the word of a wordle round', function () {
    $this->actingAs(adminUser(Role::SuperAdmin));
    $game = Game::factory()->create(['slug' => 'wordle', 'verifier' => WordleVerifier::class]);
    $round = Round::factory()->for($game)->upcoming()->create(['puzzle_id' => 1]);
    $word = app(WordleVerifier::class)->answerFor((string) $round->seed, 1);

    Livewire::test(ListRounds::class)
        ->assertTableColumnStateSet('word', $word, $round);
});

it('hides the word and change word from an admin', function () {
    $user = adminUser(Role::Admin);
    $game = Game::factory()->create(['slug' => 'wordle', 'verifier' => WordleVerifier::class]);
    GameAdmin::query()->create(['user_id' => $user->id, 'game_id' => $game->id, 'permissions' => [GamePermission::Entries->value, GamePermission::Reports->value]]);
    $this->actingAs($user);
    $round = Round::factory()->for($game)->upcoming()->create(['puzzle_id' => 1]);

    Livewire::test(ListRounds::class)
        ->assertTableColumnHidden('word')
        ->assertTableActionHidden('setWord', $round);
});

it('changes the word on an unplayed upcoming round and keeps it through regeneration', function () {
    $this->actingAs(adminUser(Role::SuperAdmin));
    $game = Game::factory()->create(['slug' => 'wordle', 'verifier' => WordleVerifier::class]);
    ScheduleEntry::factory()->create(['game_id' => $game->id, 'start_time' => '18:00']);
    app(RoundScheduler::class)->generate(CarbonImmutable::now('Asia/Kolkata'), 2);
    $round = Round::query()->where('game_id', $game->id)->orderBy('starts_at')->get()->last();
    $newId = $round->puzzle_id === 7 ? 8 : 7;

    Livewire::test(ListRounds::class)
        ->callTableAction('setWord', $round, data: ['puzzle_id' => $newId])
        ->assertHasNoTableActionErrors();

    expect($round->fresh()->puzzle_id)->toBe($newId);
    app(RoundScheduler::class)->generate(CarbonImmutable::now('Asia/Kolkata'), 2);
    expect($round->fresh()->puzzle_id)->toBe($newId);
});

it('does not offer change word once a round is played or started', function () {
    $this->actingAs(adminUser(Role::SuperAdmin));
    $game = Game::factory()->create(['slug' => 'wordle', 'verifier' => WordleVerifier::class]);
    $played = Round::factory()->for($game)->upcoming()->create();
    playSessionFor($played);
    $started = Round::factory()->for($game)->ended()->create();

    Livewire::test(ListRounds::class)
        ->assertTableActionHidden('setWord', $played)
        ->assertTableActionHidden('setWord', $started);
});

it('switches off a once entry after its date but not today or later', function () {
    $game = Game::factory()->create();
    $past = ScheduleEntry::factory()->special('2026-12-06', $game)->create();
    $today = ScheduleEntry::factory()->special('2026-12-07', $game)->create();
    $future = ScheduleEntry::factory()->special('2026-12-09', $game)->create();
    $daily = ScheduleEntry::factory()->create(['game_id' => $game->id, 'start_date' => '2026-11-01']);

    app(RoundScheduler::class)->generate(CarbonImmutable::now('Asia/Kolkata'), 3);

    expect($past->fresh()->active)->toBeFalse()
        ->and($today->fresh()->active)->toBeTrue()
        ->and($future->fresh()->active)->toBeTrue()
        ->and($daily->fresh()->active)->toBeTrue();
});
