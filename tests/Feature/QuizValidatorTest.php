<?php

use App\Games\QuizValidator;
use App\Models\Quiz;
use App\Models\QuizQuestion;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('accepts a quiz with ten valid questions', function () {
    $quiz = Quiz::factory()->withQuestions(10)->create();

    expect(QuizValidator::errors($quiz))->toBe([]);
});

it('rejects a quiz without exactly ten questions', function () {
    $quiz = Quiz::factory()->withQuestions(5)->create();

    expect(QuizValidator::errors($quiz))->toContain('A quiz needs exactly 10 questions (it has 5).');
});

it('prefixes question errors with the question number', function () {
    $quiz = Quiz::factory()->withQuestions(10)->create();
    $quiz->questions()->where('position', 3)->update(['answer' => json_encode(9)]);

    expect(QuizValidator::errors($quiz))->toBe(['Question 3: choose exactly one correct option.']);
});

it('checks each question type', function (string $type, ?array $options, mixed $answer, ?string $error) {
    $errors = QuizValidator::check($type, 'Who?', $options, $answer);

    expect($errors)->toBe($error === null ? [] : [$error]);
})->with([
    'tf valid' => [QuizQuestion::TRUE_FALSE, null, false, null],
    'tf not bool' => [QuizQuestion::TRUE_FALSE, null, 'yes', 'choose true or false as the answer.'],
    'single valid' => [QuizQuestion::SINGLE, ['A', 'B'], 1, null],
    'single out of range' => [QuizQuestion::SINGLE, ['A', 'B'], 2, 'choose exactly one correct option.'],
    'single one option' => [QuizQuestion::SINGLE, ['A'], 0, 'it needs at least two options.'],
    'single empty option' => [QuizQuestion::SINGLE, ['A', ' '], 0, 'an option is empty.'],
    'multi valid' => [QuizQuestion::MULTI, ['A', 'B', 'C'], [0, 2], null],
    'multi empty' => [QuizQuestion::MULTI, ['A', 'B'], [], 'choose at least one correct option.'],
    'multi duplicate' => [QuizQuestion::MULTI, ['A', 'B'], [1, 1], 'the correct options are invalid.'],
    'multi out of range' => [QuizQuestion::MULTI, ['A', 'B'], [0, 5], 'the correct options are invalid.'],
    'number valid' => [QuizQuestion::NUMBER, null, 9999999, null],
    'number too big' => [QuizQuestion::NUMBER, null, 10000000, 'the answer must be a whole number from 0 to 9999999.'],
    'number negative' => [QuizQuestion::NUMBER, null, -1, 'the answer must be a whole number from 0 to 9999999.'],
    'number text' => [QuizQuestion::NUMBER, null, 'abc', 'the answer must be a whole number from 0 to 9999999.'],
]);

it('flags empty question text and unknown types', function () {
    expect(QuizValidator::check(QuizQuestion::TRUE_FALSE, '  ', null, true))->toBe(['the question text is empty.'])
        ->and(QuizValidator::check('match', 'Pair these', null, null))->toBe(['the type "match" is not supported.']);
});
