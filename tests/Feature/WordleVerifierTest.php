<?php

use App\Games\Verifiers\WordleVerifier;
use App\Models\Game;
use App\Models\Round;
use Database\Seeders\GamesSeeder;

const WORDLE_ROUND_SEED = 'wordle-round-seed';

function wdVerifier(): WordleVerifier
{
    return app(WordleVerifier::class);
}

function wdRound(): Round
{
    $game = Game::factory()->create(['verifier' => WordleVerifier::class, 'config' => ['ranking' => 'first_solve']]);

    return Round::factory()->for($game)->create(['seed' => WORDLE_ROUND_SEED]);
}

/** @return list<string> list words that are not the answer for the given seed */
function wdWrongWords(string $seed, int $count): array
{
    $answer = wdVerifier()->answerFor($seed);
    $words = json_decode((string) file_get_contents(resource_path('games/wordle/words.json')), true)['words'];

    return array_slice(array_values(array_diff($words, [$answer])), 0, $count);
}

it('colours exact letters first and counts repeated letters once each', function () {
    expect(WordleVerifier::colours('ABIDE', 'ABIDE'))->toBe(array_fill(0, 5, 'correct'))
        ->and(WordleVerifier::colours('AARON', 'ALTAR'))->toBe(['correct', 'present', 'present', 'absent', 'absent'])
        ->and(WordleVerifier::colours('AMRAM', 'ABRAM'))->toBe(['correct', 'absent', 'correct', 'correct', 'correct']);
});

it('picks the same listed answer for the same seed', function () {
    $answer = wdVerifier()->answerFor(WORDLE_ROUND_SEED);

    expect(wdVerifier()->answerFor(WORDLE_ROUND_SEED))->toBe($answer)
        ->and(wdVerifier()->isWord($answer))->toBeTrue()
        ->and(wdVerifier()->reference($answer))->not->toBeNull();
});

it('uses the word the round puzzle id names, one id per listed word', function () {
    $words = json_decode((string) file_get_contents(resource_path('games/wordle/words.json')), true)['words'];

    expect(wdVerifier()->livePuzzleIds())->toBe(range(1, count($words)))
        ->and(wdVerifier()->answerFor(WORDLE_ROUND_SEED, 3))->toBe($words[2])
        ->and(wdVerifier()->answerFor(WORDLE_ROUND_SEED, count($words) + 1))->toBe(wdVerifier()->answerFor(WORDLE_ROUND_SEED));
});

it('checks a round with a puzzle id against that word', function () {
    $round = wdRound();
    $answer = wdWrongWords(WORDLE_ROUND_SEED, 1)[0];
    $round->update(['puzzle_id' => array_search($answer, json_decode((string) file_get_contents(resource_path('games/wordle/words.json')), true)['words'], true) + 1]);

    $result = wdVerifier()->verify($round->fresh(), 1, 30000, [$answer]);

    expect($result->verified)->toBeTrue()->and($result->score)->toBe(1);
});

it('passes a solved run scored by its number of guesses', function () {
    $round = wdRound();
    $moves = [...wdWrongWords(WORDLE_ROUND_SEED, 2), wdVerifier()->answerFor(WORDLE_ROUND_SEED)];
    foreach ($moves as $word) {
        wdVerifier()->guess(WORDLE_ROUND_SEED, 'session', $word);
    }

    $result = wdVerifier()->verify($round, 3, 30000, $moves, 'session');

    expect($result->verified)->toBeTrue()->and($result->score)->toBe(3);
});

it('passes an unsolved run of six guesses with a score of zero', function () {
    $result = wdVerifier()->verify(wdRound(), 0, 30000, wdWrongWords(WORDLE_ROUND_SEED, 6));

    expect($result->verified)->toBeTrue()->and($result->score)->toBe(0);
});

it('flags runs that do not add up', function (Closure $run, string $reason) {
    $result = $run(wdRound());

    expect($result->verified)->toBeFalse()->and($result->reason)->toContain($reason);
})->with([
    'no guesses' => [fn (Round $r) => wdVerifier()->verify($r, 0, 1000, []), 'Expected one to six guesses.'],
    'seven guesses' => [fn (Round $r) => wdVerifier()->verify($r, 0, 1000, wdWrongWords(WORDLE_ROUND_SEED, 7)), 'Expected one to six guesses.'],
    'not a word' => [fn (Round $r) => wdVerifier()->verify($r, 0, 1000, ['ZZZZZ']), 'Guess 1 is not a word from the list.'],
    'guesses not checked in play' => [fn (Round $r) => wdVerifier()->verify($r, 0, 1000, wdWrongWords(WORDLE_ROUND_SEED, 1), 'unplayed'), 'do not match the ones checked during play'],
    'guessing after the answer' => [fn (Round $r) => wdVerifier()->verify($r, 2, 1000, [wdVerifier()->answerFor(WORDLE_ROUND_SEED), ...wdWrongWords(WORDLE_ROUND_SEED, 1)]), 'carried on after the word was found'],
    'wrong score' => [fn (Round $r) => wdVerifier()->verify($r, 1, 1000, wdWrongWords(WORDLE_ROUND_SEED, 2)), 'Claimed 1 but the guesses give 0.'],
]);

it('stops recording guesses once the game is over', function () {
    $answer = wdVerifier()->answerFor(WORDLE_ROUND_SEED);
    wdVerifier()->guess(WORDLE_ROUND_SEED, 'session', $answer);

    $again = wdVerifier()->guess(WORDLE_ROUND_SEED, 'session', wdWrongWords(WORDLE_ROUND_SEED, 1)[0]);

    expect($again['over'])->toBeTrue()->and($again['result'])->toBe([])
        ->and(wdVerifier()->checkedGuesses('session'))->toBe([$answer]);
});

it('seeds Bible Wordle as a one-try first-solve game', function () {
    $definition = GamesSeeder::definitions()['wordle'];

    expect($definition['verifier'])->toBe(WordleVerifier::class)
        ->and($definition['attempts_per_round'])->toBe(1)
        ->and($definition['config']['ranking'])->toBe('first_solve');
});
