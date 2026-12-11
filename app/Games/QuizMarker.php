<?php

namespace App\Games;

use App\Models\QuizQuestion;

/**
 * Marks one quiz answer and scores it. Pure rules, no database: the verifier
 * and the results page both use it, and the client never sees the answer key.
 */
class QuizMarker
{
    public const BASE_POINTS = 50;

    public const MAX_SPEED_BONUS = 15;

    /** One bonus point for every this many whole seconds left on the timer. */
    public const SECONDS_PER_BONUS_POINT = 2;

    public const MAX_NUMBER_DIGITS = 7;

    private const DEFAULT_SECONDS = [
        QuizQuestion::TRUE_FALSE => 30,
        QuizQuestion::SINGLE => 30,
        QuizQuestion::MULTI => 30,
        QuizQuestion::NUMBER => 30,
    ];

    public static function defaultSeconds(string $type): int
    {
        return self::DEFAULT_SECONDS[$type] ?? 30;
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
     * times the question weight plus a speed bonus of one point per two whole
     * seconds left (at most MAX_SPEED_BONUS). A skipped question gets no bonus.
     */
    public static function points(QuizQuestion $question, mixed $response, int $elapsedMs, bool $skipped = false): int
    {
        if (! self::isCorrect($question->type, $question->answer, $response)) {
            return 0;
        }

        $base = self::basePoints($question);
        if ($skipped) {
            return $base;
        }

        $leftMs = max(0, $question->secondsAllowed() * 1000 - max(0, $elapsedMs));
        $bonus = intdiv($leftMs, self::SECONDS_PER_BONUS_POINT * 1000);

        return $base + min(self::MAX_SPEED_BONUS, $bonus);
    }

    /**
     * The best a question can give, used to cap a claimed score.
     */
    public static function maxPoints(QuizQuestion $question): int
    {
        return self::basePoints($question) + self::MAX_SPEED_BONUS;
    }

    /**
     * What a correct answer is worth before any speed bonus.
     */
    public static function basePoints(QuizQuestion $question): int
    {
        return (int) round(self::BASE_POINTS * $question->points_weight);
    }

    /**
     * The most speed bonus a question can give, shown to players up front.
     */
    public static function maxBonus(QuizQuestion $question): int
    {
        return min(self::MAX_SPEED_BONUS, intdiv($question->secondsAllowed(), self::SECONDS_PER_BONUS_POINT));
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
