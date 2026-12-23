<?php

use App\Games\Verifiers\WordleVerifier;
use App\Models\Game;
use App\Models\PlaySession;
use App\Models\Round;
use App\Models\User;

const WORDLE_GUESS_TOKEN = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

/** @return array{0: User, 1: Round} */
function wordleSession(): array
{
    $user = User::factory()->approved()->create();
    $game = Game::factory()->create(['verifier' => WordleVerifier::class, 'config' => ['ranking' => 'first_solve']]);
    $round = Round::factory()->for($game)->create(['seed' => 'guess-round']);

    PlaySession::query()->create([
        'round_id' => $round->id,
        'seed' => 'guess-layout',
        'user_id' => $user->id,
        'token_hash' => hash('sha256', WORDLE_GUESS_TOKEN),
        'started_at' => now(),
        'ip_hash' => hash('sha256', 'ip'),
        'user_agent_hash' => hash('sha256', 'ua'),
    ]);

    return [$user, $round];
}

function wordleWrongWord(Round $round): string
{
    $answer = app(WordleVerifier::class)->answerFor((string) $round->seed);

    return $answer === 'ABIDE' ? 'ANGEL' : 'ABIDE';
}

it('returns the colours of a guess without the answer', function () {
    [$user, $round] = wordleSession();

    $this->actingAs($user)->postJson(route('play.guess'), ['token' => WORDLE_GUESS_TOKEN, 'guess' => strtolower(wordleWrongWord($round))])
        ->assertOk()
        ->assertJsonCount(5, 'result')
        ->assertJson(['guesses' => 1, 'solved' => false, 'over' => false])
        ->assertJsonMissingPath('answer');
});

it('rejects a word that is not on the list without using a guess', function () {
    [$user] = wordleSession();

    $this->actingAs($user)->postJson(route('play.guess'), ['token' => WORDLE_GUESS_TOKEN, 'guess' => 'ZZZZZ'])
        ->assertUnprocessable();

    expect(app(WordleVerifier::class)->checkedGuesses('guess-layout'))->toBe([]);
});

it('reveals the answer and verse once solved, then refuses more guesses', function () {
    [$user, $round] = wordleSession();
    $answer = app(WordleVerifier::class)->answerFor((string) $round->seed);

    $this->actingAs($user)->postJson(route('play.guess'), ['token' => WORDLE_GUESS_TOKEN, 'guess' => $answer])
        ->assertOk()
        ->assertJson(['solved' => true, 'over' => true, 'answer' => $answer, 'reference' => app(WordleVerifier::class)->reference($answer)]);

    $this->actingAs($user)->postJson(route('play.guess'), ['token' => WORDLE_GUESS_TOKEN, 'guess' => wordleWrongWord($round)])
        ->assertConflict();
});

it('checks guesses against the word the round puzzle id names', function () {
    [$user, $round] = wordleSession();
    $answer = wordleWrongWord($round);
    $words = json_decode((string) file_get_contents(resource_path('games/wordle/words.json')), true)['words'];
    $round->update(['puzzle_id' => array_search($answer, $words, true) + 1]);

    $this->actingAs($user)->postJson(route('play.guess'), ['token' => WORDLE_GUESS_TOKEN, 'guess' => $answer])
        ->assertOk()
        ->assertJson(['solved' => true, 'answer' => $answer]);
});

it('does not take guesses on another player session', function () {
    wordleSession();

    $this->actingAs(User::factory()->approved()->create())
        ->postJson(route('play.guess'), ['token' => WORDLE_GUESS_TOKEN, 'guess' => 'ABIDE'])
        ->assertNotFound();
});
