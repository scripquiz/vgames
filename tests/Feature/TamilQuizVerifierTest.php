<?php

use App\Games\QuizMarker;
use App\Games\Verifiers\TamilQuizVerifier;
use App\Models\Game;
use App\Models\Quiz;
use App\Models\QuizQuestion;
use App\Models\Round;

function tqRound(?Quiz $quiz = null): Round
{
    $quiz ??= Quiz::factory()->withQuestions()->create(['active' => true]);
    $game = Game::factory()->create(['verifier' => TamilQuizVerifier::class]);

    return Round::factory()->for($game)->create(['puzzle_id' => $quiz->id]);
}

/**
 * Correct answers to every question, each given $ms after it appeared.
 *
 * @return list<array{q: int, a: mixed, t: int}>
 */
function tqMoves(Round $round, int $ms = 4000): array
{
    return Quiz::find($round->puzzle_id)->questions
        ->map(fn ($question): array => ['q' => $question->position, 'a' => $question->answer, 't' => $ms])
        ->all();
}

function tqBest(Round $round, int $ms = 4000): int
{
    return Quiz::find($round->puzzle_id)->questions
        ->sum(fn ($question): int => QuizMarker::points($question, $question->answer, $ms));
}

it('recomputes the score from the stored answer key', function () {
    $round = tqRound();
    $best = tqBest($round);

    $result = (new TamilQuizVerifier)->verify($round, 0, 40000, tqMoves($round));

    expect($result->verified)->toBeTrue()
        ->and($result->score)->toBe($best)
        ->and($best)->toBeGreaterThan(0);
});

it('scores skipped and wrong answers as zero', function () {
    $round = tqRound();
    $moves = tqMoves($round);
    $moves[0]['a'] = null;
    $moves[1]['a'] = 'not an answer';

    $result = (new TamilQuizVerifier)->verify($round, 0, 40000, $moves);

    expect($result->verified)->toBeTrue()
        ->and($result->score)->toBeLessThan(tqBest($round));
});

it('flags a claim above what the answers earn', function () {
    $round = tqRound();

    $result = (new TamilQuizVerifier)->verify($round, tqBest($round) + 1, 40000, tqMoves($round));

    expect($result->verified)->toBeFalse()
        ->and($result->reason)->toContain('Claimed');
});

it('flags forged answers', function (callable $forge) {
    $round = tqRound();

    expect((new TamilQuizVerifier)->verify($round, 0, 40000, $forge(tqMoves($round)))->verified)->toBeFalse();
})->with([
    'too few answers' => [fn (array $m) => array_slice($m, 0, 9)],
    'wrong question order' => [fn (array $m) => array_reverse($m)],
    'negative time' => [fn (array $m) => array_replace($m, [0 => [...$m[0], 't' => -5]])],
    'non-integer time' => [fn (array $m) => array_replace($m, [0 => [...$m[0], 't' => '4000']])],
    'answered instantly' => [fn (array $m) => array_replace($m, [0 => [...$m[0], 't' => 100]])],
    'far past the question limit' => [fn (array $m) => array_replace($m, [0 => [...$m[0], 't' => 120000]])],
    'not an answer object' => [fn (array $m) => array_replace($m, [0 => 'x'])],
]);

it('flags question times longer than the round', function () {
    $round = tqRound();

    $result = (new TamilQuizVerifier)->verify($round, 0, 1000, tqMoves($round));

    expect($result->verified)->toBeFalse()
        ->and($result->reason)->toContain('add up');
});

it('flags a late submission', function () {
    $round = tqRound();

    expect((new TamilQuizVerifier)->verify($round, 0, 40000, tqMoves($round), null, 3_600_000)->verified)->toBeFalse();
});

it('flags a round whose quiz is missing or incomplete', function () {
    $incomplete = Quiz::factory()->withQuestions(9)->create();

    expect((new TamilQuizVerifier)->verify(tqRound($incomplete), 0, 1000, [])->verified)->toBeFalse();
});

it('offers only playable quizzes to live rounds', function () {
    $playable = Quiz::factory()->withQuestions()->create(['active' => true]);
    Quiz::factory()->withQuestions()->inactive()->create();

    expect((new TamilQuizVerifier)->livePuzzleIds())->toBe([$playable->id])
        ->and((new TamilQuizVerifier)->puzzleKey('seed', $playable->id))->toBe("quiz-{$playable->id}");
});

it('marks every question type from answers stored in the database', function () {
    $quiz = Quiz::factory()->create();
    $states = [
        QuizQuestion::factory()->trueFalse(false),
        QuizQuestion::factory()->trueFalse(true),
        QuizQuestion::factory()->multi([0, 2]),
        QuizQuestion::factory()->number(0),
        QuizQuestion::factory()->number(1234567),
    ];
    foreach (range(1, Quiz::QUESTION_COUNT) as $position) {
        ($states[$position - 1] ?? QuizQuestion::factory())->for($quiz)->create(['position' => $position]);
    }
    $round = tqRound($quiz);
    $moves = tqMoves($round);
    $moves[2]['a'] = [2, 0];
    $moves[3]['a'] = '0';
    $moves[4]['a'] = '1234567';

    $result = (new TamilQuizVerifier)->verify($round, 0, 40000, $moves);

    expect($result->verified)->toBeTrue()
        ->and($result->score)->toBe(tqBest($round));
});

it('gives no speed bonus to a skipped question that is answered correctly', function () {
    $round = tqRound();
    $moves = tqMoves($round);
    $question = Quiz::find($round->puzzle_id)->questions->first();
    $moves[0]['s'] = true;

    $result = (new TamilQuizVerifier)->verify($round, 0, 40000, $moves);

    expect($result->verified)->toBeTrue()
        ->and($result->score)->toBe(tqBest($round) - QuizMarker::points($question, $question->answer, 4000) + QuizMarker::points($question, $question->answer, 4000, skipped: true));
});

it('flags a malformed skipped marker', function () {
    $round = tqRound();
    $moves = tqMoves($round);
    $moves[0]['s'] = 'yes';

    expect((new TamilQuizVerifier)->verify($round, 0, 40000, $moves)->verified)->toBeFalse();
});
