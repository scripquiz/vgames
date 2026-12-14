<?php

use App\Enums\QuizClashStatus;
use App\Enums\Role;
use App\Exceptions\QuizClashException;
use App\Filament\Resources\QuizClashSessions\Pages\CreateQuizClashSession;
use App\Filament\Resources\QuizClashSessions\Pages\ListQuizClashSessions;
use App\Models\QuizClashPlayer;
use App\Models\QuizClashSession;
use App\Models\User;
use App\Services\QuizClashEngine;
use Database\Seeders\GamesSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(now()->startOfMinute());
    Cache::flush();
    $this->engine = app(QuizClashEngine::class);
    $this->start = now()->addMinutes(3);
    $this->session = QuizClashSession::factory()->withQuestions()->startingAt($this->start)->create();
});

function clashPlayer(QuizClashSession $session, array $attrs = []): QuizClashPlayer
{
    return QuizClashPlayer::factory()->create(['quiz_clash_session_id' => $session->id, 'user_id' => User::factory()->approved()->create()->id] + $attrs);
}

it('opens the lobby 5 minutes early and rejects joins before that', function () {
    $user = User::factory()->approved()->create();
    $early = QuizClashSession::factory()->startingAt(now()->addMinutes(30))->create();

    expect(fn () => $this->engine->join($early, $user))->toThrow(QuizClashException::class);
    expect($this->engine->join($this->session, $user)->user_id)->toBe($user->id);
});

it('keeps the seat on a rejoin and never exceeds the seat limit', function () {
    $this->session->update(['max_players' => 2]);
    [$a, $b, $c] = User::factory()->approved()->count(3)->create();

    $first = $this->engine->join($this->session, $a);
    $this->engine->join($this->session, $b);

    expect($this->engine->join($this->session, $a)->id)->toBe($first->id);
    expect(fn () => $this->engine->join($this->session, $c))->toThrow(QuizClashException::class, 'Game full.');
    expect($this->engine->playerCount($this->session))->toBe(2);
});

it('allows joining until question 4 starts and not after', function () {
    $q3 = $this->start->copy()->addSeconds(2 * 120 + 60);
    $q4 = $this->start->copy()->addSeconds(3 * 120);

    expect($this->engine->join($this->session, User::factory()->approved()->create(), $q3))->toBeInstanceOf(QuizClashPlayer::class);
    expect(fn () => $this->engine->join($this->session, User::factory()->approved()->create(), $q4))->toThrow(QuizClashException::class);
});

it('scores 100 plus seconds remaining and 0 for a wrong answer', function () {
    $fast = clashPlayer($this->session);
    $wrong = clashPlayer($this->session);

    $at = $this->start->copy()->addSeconds(10);
    expect($this->engine->answer($this->session, $fast, 1, 1, $at)['points'])->toBe(190)
        ->and($this->engine->answer($this->session, $wrong, 1, 0, $at)['points'])->toBe(0);
    expect($fast->fresh()->score)->toBe(190);
});

it('rejects duplicate and late answers', function () {
    $player = clashPlayer($this->session);
    $at = $this->start->copy()->addSeconds(5);

    $this->engine->answer($this->session, $player, 1, 1, $at);
    expect(fn () => $this->engine->answer($this->session, $player, 1, 0, $at))->toThrow(QuizClashException::class, 'already answered');
    expect(fn () => $this->engine->answer($this->session, $player, 2, 1, $at))->toThrow(QuizClashException::class);
    expect(fn () => $this->engine->answer($this->session, clashPlayer($this->session), 1, 1, $this->start->copy()->addSeconds(103)))->toThrow(QuizClashException::class);
});

it('gives full ties a unique stable rank by time, then join time, then id', function () {
    $a = clashPlayer($this->session, ['score' => 100, 'total_ms' => 5000, 'joined_at' => now()]);
    $b = clashPlayer($this->session, ['score' => 100, 'total_ms' => 4000, 'joined_at' => now()]);
    $c = clashPlayer($this->session, ['score' => 100, 'total_ms' => 4000, 'joined_at' => now()->subMinute()]);
    $d = clashPlayer($this->session, ['score' => 100, 'total_ms' => 4000, 'joined_at' => now()->subMinute()]);

    $ids = array_column($this->engine->computeStandings($this->session), 'id');

    expect($ids)->toBe([$c->id, $d->id, $b->id, $a->id]);
});

it('never leaks the correct answer while a question is open', function () {
    $user = User::factory()->approved()->create();
    $this->engine->join($this->session, $user);
    $this->travelTo($this->start->copy()->addSeconds(10));

    $json = $this->actingAs($user)->getJson(route('quiz-clash.state'))->assertOk()->json();

    expect($json['state'])->toBe('question')
        ->and($json['question']['options'])->toHaveCount(4)
        ->and(json_encode($json))->not->toContain('correct');
});

it('reveals results only after the grace period', function () {
    $user = User::factory()->approved()->create();
    $this->engine->join($this->session, $user);

    $this->travelTo($this->start->copy()->addSeconds(101));
    $this->actingAs($user)->getJson(route('quiz-clash.state'))->assertJsonPath('revealed', false)->assertJsonMissingPath('reveal');

    $this->travelTo($this->start->copy()->addSeconds(103));
    $this->getJson(route('quiz-clash.state'))->assertJsonPath('revealed', true)->assertJsonPath('reveal.correct_index', 1);
});

it('serves join and answer through the endpoints and blocks guests and unapproved users', function () {
    $this->postJson(route('quiz-clash.join'))->assertUnauthorized();

    $pending = User::factory()->create(['approved_at' => null]);
    $this->actingAs($pending)->postJson(route('quiz-clash.join'))->assertForbidden();

    $user = User::factory()->approved()->create();
    $this->actingAs($user)->postJson(route('quiz-clash.join'))->assertOk()->assertJson(['joined' => true]);

    $this->travelTo($this->start->copy()->addSeconds(5));
    $this->postJson(route('quiz-clash.answer'), ['position' => 1, 'choice' => 1])->assertOk()->assertJsonMissingPath('correct');
    $this->postJson(route('quiz-clash.answer'), ['position' => 1, 'choice' => 1])->assertStatus(409);
});

it('finishes ended games and prunes old answers in housekeeping', function () {
    $player = clashPlayer($this->session, ['score' => 150]);
    $this->travelTo($this->session->endsAt()->addMinutes(1));

    $this->artisan('quiz-clash:housekeep')->assertSuccessful();

    expect($this->session->fresh()->status)->toBe(QuizClashStatus::Finished)
        ->and($player->fresh()->rank)->toBe(1);
});

it('redirects the generic game page and shows the home card', function () {
    $this->seed(GamesSeeder::class);

    $this->get(route('home'))->assertOk()->assertSee($this->session->title);
    $this->get(route('games.show', 'quiz-clash'))->assertRedirect(route('quiz-clash.show'));
});

it('lets an admin schedule a game and rejects an overlapping one', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(adminUser(Role::SuperAdmin));

    Livewire::test(ListQuizClashSessions::class)->assertCanSeeTableRecords([$this->session]);

    Livewire::test(CreateQuizClashSession::class)
        ->fillForm(['title' => 'Clash', 'starts_at' => $this->start->copy()->addMinutes(2), 'max_players' => 100])
        ->call('create')
        ->assertHasFormErrors(['starts_at']);
});
