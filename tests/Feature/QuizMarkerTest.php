<?php

use App\Games\QuizMarker;
use App\Models\Quiz;
use App\Models\QuizQuestion;

it('marks true/false only on a real boolean', function () {
    expect(QuizMarker::isCorrect('tf', true, true))->toBeTrue()
        ->and(QuizMarker::isCorrect('tf', true, false))->toBeFalse()
        ->and(QuizMarker::isCorrect('tf', false, false))->toBeTrue()
        ->and(QuizMarker::isCorrect('tf', true, 1))->toBeFalse()
        ->and(QuizMarker::isCorrect('tf', true, 'true'))->toBeFalse()
        ->and(QuizMarker::isCorrect('tf', true, null))->toBeFalse();
});

it('marks single choice by exact index', function () {
    expect(QuizMarker::isCorrect('single', 2, 2))->toBeTrue()
        ->and(QuizMarker::isCorrect('single', 2, 1))->toBeFalse()
        ->and(QuizMarker::isCorrect('single', 0, 0))->toBeTrue()
        ->and(QuizMarker::isCorrect('single', 2, '2'))->toBeFalse()
        ->and(QuizMarker::isCorrect('single', 2, [2]))->toBeFalse();
});

it('marks multi choice all-or-nothing', function () {
    expect(QuizMarker::isCorrect('multi', [0, 2], [2, 0]))->toBeTrue()
        ->and(QuizMarker::isCorrect('multi', [0, 2], [0, 2, 2]))->toBeTrue()
        ->and(QuizMarker::isCorrect('multi', [0, 2], [0]))->toBeFalse()
        ->and(QuizMarker::isCorrect('multi', [0, 2], [0, 2, 3]))->toBeFalse()
        ->and(QuizMarker::isCorrect('multi', [0, 2], []))->toBeFalse()
        ->and(QuizMarker::isCorrect('multi', [0, 2], ['0', '2']))->toBeFalse()
        ->and(QuizMarker::isCorrect('multi', [0, 2], 0))->toBeFalse();
});

it('accepts only whole numbers of up to seven ASCII digits', function () {
    expect(QuizMarker::isCorrect('number', 40, '40'))->toBeTrue()
        ->and(QuizMarker::isCorrect('number', 40, 40))->toBeTrue()
        ->and(QuizMarker::isCorrect('number', 40, '040'))->toBeTrue()
        ->and(QuizMarker::isCorrect('number', 9999999, '9999999'))->toBeTrue()
        ->and(QuizMarker::isCorrect('number', 12345678, '12345678'))->toBeFalse()
        ->and(QuizMarker::isCorrect('number', 40, '40.0'))->toBeFalse()
        ->and(QuizMarker::isCorrect('number', 40, '-40'))->toBeFalse()
        ->and(QuizMarker::isCorrect('number', 40, ' 40'))->toBeFalse()
        ->and(QuizMarker::isCorrect('number', 40, "40\n"))->toBeFalse()
        ->and(QuizMarker::isCorrect('number', 40, '4a'))->toBeFalse()
        ->and(QuizMarker::isCorrect('number', 40, '௪௦'))->toBeFalse()
        ->and(QuizMarker::isCorrect('number', 0, '0'))->toBeTrue()
        ->and(QuizMarker::isCorrect('number', 40, ''))->toBeFalse();
});

it('treats an unknown type as wrong', function () {
    expect(QuizMarker::isCorrect('match', [], []))->toBeFalse();
});

it('scores a correct answer with a speed bonus that fades over the time allowed', function () {
    $question = new QuizQuestion(['type' => 'single', 'answer' => 1, 'points_weight' => 1]);

    expect(QuizMarker::points($question, 1, 0))->toBe(65)
        ->and(QuizMarker::points($question, 1, 10_000))->toBe(60)
        ->and(QuizMarker::points($question, 1, 11_000))->toBe(59)
        ->and(QuizMarker::points($question, 1, 28_000))->toBe(51)
        ->and(QuizMarker::points($question, 1, 30_000))->toBe(50)
        ->and(QuizMarker::points($question, 1, 90_000))->toBe(50)
        ->and(QuizMarker::points($question, 1, -500))->toBe(65)
        ->and(QuizMarker::points($question, 0, 0))->toBe(0);

    expect(QuizMarker::points($question, 1, 0, skipped: true))->toBe(50)
        ->and(QuizMarker::points($question, 0, 0, skipped: true))->toBe(0);
});

it('weights true/false lower and honours a per-question time limit', function () {
    $tf = new QuizQuestion(['type' => 'tf', 'answer' => true, 'points_weight' => 0.5]);
    $slow = new QuizQuestion(['type' => 'number', 'answer' => 7, 'points_weight' => 1, 'time_limit' => 60]);

    expect(QuizMarker::points($tf, true, 0))->toBe(40)
        ->and(QuizMarker::maxPoints($tf))->toBe(40)
        ->and(QuizMarker::points($slow, '7', 30_000))->toBe(65)
        ->and(QuizMarker::maxPoints($slow))->toBe(65);
});

it('builds a ten-question quiz with the factory and hides answers from the public payload', function () {
    $quiz = Quiz::factory()->withQuestions()->create();

    expect($quiz->questions)->toHaveCount(10)
        ->and(Quiz::playableIds())->toBe([$quiz->id]);

    $payload = $quiz->questions->first()->publicPayload();
    expect($payload)->not->toHaveKeys(['answer', 'explanation'])
        ->and($payload['seconds'])->toBe(30);
});

it('does not offer inactive or incomplete quizzes', function () {
    Quiz::factory()->withQuestions()->inactive()->create();
    Quiz::factory()->withQuestions(9)->create();

    expect(Quiz::playableIds())->toBe([]);
});
