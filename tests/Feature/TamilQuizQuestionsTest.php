<?php

use App\Games\Verifiers\TamilQuizVerifier;
use App\Models\Game;
use App\Models\PlaySession;
use App\Models\Quiz;
use App\Models\Round;
use App\Models\User;

/**
 * A live quiz round with an open session for $user; returns the session and its plain token.
 *
 * @return array{0: PlaySession, 1: string}
 */
function quizSession(User $user, ?Quiz $quiz = null, array $roundAttributes = []): array
{
    $quiz ??= Quiz::factory()->withQuestions()->create(['active' => true]);
    $game = Game::factory()->create(['verifier' => TamilQuizVerifier::class]);
    $round = Round::factory()->for($game)->create(['puzzle_id' => $quiz->id, ...$roundAttributes]);
    $token = str_repeat('a', 40);

    $session = PlaySession::query()->create([
        'round_id' => $round->id,
        'seed' => 'layout',
        'user_id' => $user->id,
        'token_hash' => hash('sha256', $token),
        'started_at' => now(),
        'ip_hash' => hash('sha256', 'ip'),
        'user_agent_hash' => hash('sha256', 'ua'),
    ]);

    return [$session, $token];
}

it('serves the questions without answers or explanations', function () {
    $user = User::factory()->approved()->create();
    [, $token] = quizSession($user);

    $response = $this->actingAs($user)->postJson(route('play.questions'), ['token' => $token])->assertOk();

    expect($response->json('questions'))->toHaveCount(Quiz::QUESTION_COUNT)
        ->and($response->getContent())->not->toContain('"answer"')
        ->and($response->getContent())->not->toContain('explanation');
});

it('requires a login', function () {
    $this->postJson(route('play.questions'), ['token' => str_repeat('a', 40)])->assertUnauthorized();
});

it('hides the questions from other players', function () {
    [, $token] = quizSession(User::factory()->approved()->create());

    $this->actingAs(User::factory()->approved()->create())
        ->postJson(route('play.questions'), ['token' => $token])
        ->assertNotFound();
});

it('hides the questions once the attempt is submitted', function () {
    $user = User::factory()->approved()->create();
    [$session, $token] = quizSession($user);
    $session->update(['submitted_at' => now()]);

    $this->actingAs($user)->postJson(route('play.questions'), ['token' => $token])->assertNotFound();
});

it('refuses questions after the round has closed', function () {
    $user = User::factory()->approved()->create();
    [, $token] = quizSession($user, roundAttributes: ['starts_at' => now()->subDays(2), 'ends_at' => now()->subDay()]);

    $this->actingAs($user)->postJson(route('play.questions'), ['token' => $token])->assertStatus(410);
});

it('reports a quiz that is missing questions', function () {
    $user = User::factory()->approved()->create();
    [, $token] = quizSession($user, Quiz::factory()->withQuestions(9)->create());

    $this->actingAs($user)->postJson(route('play.questions'), ['token' => $token])->assertNotFound();
});
