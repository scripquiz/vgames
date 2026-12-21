<?php

use App\Games\Verifiers\TamilQuizVerifier;
use App\Models\Game;
use App\Models\Quiz;
use App\Models\Round;

function quizRound(array $roundState = [], string $slug = 'tamil-quiz'): array
{
    $quiz = Quiz::factory()->withQuestions()->create(['active' => true]);
    $game = Game::factory()->create(['slug' => $slug, 'verifier' => TamilQuizVerifier::class]);
    $round = Round::factory()->for($game)->ended()->create(['puzzle_id' => $quiz->id, ...$roundState]);

    return [$game, $quiz, $round];
}

it('shows the answer sheet once the round has closed and been finalized', function () {
    [$game, $quiz] = quizRound(['finalized_at' => now()]);

    $this->get(route('leaderboards.show', $game))
        ->assertOk()
        ->assertSee('Answers')
        ->assertDontSee('Answer sheet');

    $this->get(route('leaderboards.show', [$game, 'view' => 'answers']))
        ->assertOk()
        ->assertSee('Answer sheet')
        ->assertSee($quiz->questions()->first()->question);
});

it('shows true and false answers in Tamil', function () {
    [$game, $quiz] = quizRound(['finalized_at' => now()]);
    $quiz->questions()->first()->update(['type' => 'tf', 'options' => null, 'answer' => true]);

    $this->get(route('leaderboards.show', [$game, 'view' => 'answers']))
        ->assertOk()
        ->assertSee('சரி')
        ->assertDontSee('Answer:');
});

it('keeps the answers hidden until the round is finalized', function () {
    [$game] = quizRound();

    $this->get(route('leaderboards.show', [$game, 'view' => 'answers']))->assertOk()->assertDontSee('Answer sheet');
});

it('keeps the answers hidden while the round is still live', function () {
    [$game] = quizRound(['starts_at' => now()->subHour(), 'ends_at' => now()->addHour(), 'finalized_at' => now()]);

    $this->get(route('leaderboards.show', [$game, 'view' => 'answers']))->assertOk()->assertDontSee('Answer sheet');
});

it('does not show an answer sheet for other games', function () {
    [$game] = quizRound(['finalized_at' => now()], 'word-search');

    $this->get(route('leaderboards.show', [$game, 'view' => 'answers']))->assertOk()->assertDontSee('Answer sheet');
});

it('explains how to play on the game page', function () {
    [$game] = quizRound(['finalized_at' => now()]);

    $this->get(route('games.show', $game))->assertOk()->assertSee('aria-label="How to play"', false)->assertSee('Question types');
});

it('shows the quiz subject in brackets after the game name', function () {
    [$game, $quiz] = quizRound(['finalized_at' => now()]);
    $quiz->update(['subject' => 'Bible']);

    $this->get(route('leaderboards.show', $game))
        ->assertOk()
        ->assertSee('(Bible)', false);
});

it('shows no brackets when the quiz has no subject', function () {
    [$game] = quizRound(['finalized_at' => now()]);

    $this->get(route('leaderboards.show', $game))
        ->assertOk()
        ->assertSee(e($game->name).'</h1>', false);
});
