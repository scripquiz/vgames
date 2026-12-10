<?php

namespace App\Games;

use App\Models\QuizQuestion;

/**
 * Marks one quiz answer and scores it. Pure rules, no database: the verifier
 * and the results page both use it, and the client never sees the answer key.
 */
class QuizMarker
{
    public const BASE_POINTS = 100;

    public const MAX_SPEED_BONUS = 50;

    public const MAX_NUMBER_DIGITS = 7;

    private const DEFAULT_SECONDS = [
        QuizQuestion::TRUE_FALSE => 15,
        QuizQuestion::SINGLE => 20,
        QuizQuestion::MULTI => 30,
        QuizQuestion::NUMBER => 30,
    ];

    public static function defaultSeconds(string $type): int
    {
        return self::DEFAULT_SECONDS[$type] ?? 20;
    }

    /**
     * Whether $response is exactly right. Anything malformed is simply wrong.
     */
    public static function isCorrect(string $type, mixed $answer, mixed $response): bool
    {
        return match ($type) {
            QuizQuestion::TRUE_FALSE => is_bool($response) && $response === $answer,
            QuizQuestion::SINGLE => is_int($response) && $response === $answer,
            QuizQuestion::MULTI => self::sameSet($answer, $response),
            QuizQuestion::NUMBER => ($number = self::wholeNumber($response)) !== null && $number === $answer,
            default => false,
        };
    }

    /**
     * Points for one answer: nothing when wrong, otherwise the base points
     * times the question weight plus a speed bonus that falls linearly to zero
     * over the time allowed.
     */
    public static function points(QuizQuestion $question, mixed $response, int $elapsedMs): int
    {
        if (! self::isCorrect($question->type, $question->answer, $response)) {
            return 0;
        }

        $allowedMs = $question->secondsAllowed() * 1000;
        $left = max(0.0, 1 - max(0, $elapsedMs) / $allowedMs);

        return (int) round(self::BASE_POINTS * $question->points_weight)
            + (int) round(self::MAX_SPEED_BONUS * $left);
    }

    /**
     * The best a question can give, used to cap a claimed score.
     */
    public static function maxPoints(QuizQuestion $question): int
    {
        return (int) round(self::BASE_POINTS * $question->points_weight) + self::MAX_SPEED_BONUS;
    }

    /**
     * A whole number of at most seven ASCII digits, as an int; null for anything else
     * (Tamil digits, signs, decimals, spaces, letters, empty).
     */
    public static function wholeNumber(mixed $value): ?int
    {
        if (is_int($value)) {
            $value = (string) $value;
        }
        if (! is_string($value) || preg_match('/\A[0-9]{1,'.self::MAX_NUMBER_DIGITS.'}\z/', $value) !== 1) {
            return null;
        }

        return (int) $value;
    }

    private static function sameSet(mixed $answer, mixed $response): bool
    {
        if (! is_array($answer) || ! is_array($response) || $response === []) {
            return false;
        }
        foreach ($response as $index) {
            if (! is_int($index)) {
                return false;
            }
        }

        $given = array_values(array_unique($response));
        $expected = array_values(array_unique($answer));
        sort($given);
        sort($expected);

        return $given === $expected;
    }
}
