<?php

namespace App\Games;

use App\Models\Quiz;
use App\Models\QuizQuestion;

class QuizValidator
{
    public const NUMBER_MAX = 9999999;

    /**
     * Everything that stops a quiz from being played, as readable messages.
     *
     * @return list<string>
     */
    public static function errors(Quiz $quiz): array
    {
        $questions = $quiz->questions()->get();
        $errors = [];

        if ($questions->count() !== Quiz::QUESTION_COUNT) {
            $errors[] = 'A quiz needs exactly '.Quiz::QUESTION_COUNT.' questions (it has '.$questions->count().').';
        }

        foreach ($questions->values() as $index => $question) {
            foreach (self::questionErrors($question) as $message) {
                $errors[] = 'Question '.($index + 1).': '.$message;
            }
        }

        return $errors;
    }

    /**
     * Switches an active quiz off when it cannot be played and returns what is wrong.
     *
     * @return list<string>
     */
    public static function deactivateIfInvalid(Quiz $quiz): array
    {
        if (! $quiz->active) {
            return [];
        }

        $errors = self::errors($quiz);

        if ($errors !== []) {
            $quiz->update(['active' => false]);
        }

        return $errors;
    }

    /**
     * @return list<string>
     */
    public static function questionErrors(QuizQuestion $question): array
    {
        return self::check(
            (string) $question->type,
            (string) $question->question,
            $question->options,
            $question->answer,
        );
    }

    /**
     * @param  array<int, mixed>|null  $options
     * @return list<string>
     */
    public static function check(string $type, string $text, ?array $options, mixed $answer): array
    {
        $errors = [];

        if (trim($text) === '') {
            $errors[] = 'the question text is empty.';
        }

        if (! array_key_exists($type, QuizQuestion::TYPES)) {
            return [...$errors, 'the type "'.$type.'" is not supported.'];
        }

        $count = is_array($options) ? count($options) : 0;
        $hasOptions = in_array($type, [QuizQuestion::SINGLE, QuizQuestion::MULTI], true);

        if ($hasOptions) {
            if ($count < 2) {
                $errors[] = 'it needs at least two options.';
            }
            if (collect($options ?? [])->contains(fn ($option): bool => ! is_string($option) || trim($option) === '')) {
                $errors[] = 'an option is empty.';
            }
        }

        $inRange = fn (mixed $index): bool => is_int($index) && $index >= 0 && $index < $count;

        switch ($type) {
            case QuizQuestion::TRUE_FALSE:
                if (! is_bool($answer)) {
                    $errors[] = 'choose true or false as the answer.';
                }
                break;

            case QuizQuestion::SINGLE:
                if (! $inRange($answer)) {
                    $errors[] = 'choose exactly one correct option.';
                }
                break;

            case QuizQuestion::MULTI:
                if (! is_array($answer) || $answer === []) {
                    $errors[] = 'choose at least one correct option.';
                } elseif (collect($answer)->contains(fn ($index): bool => ! $inRange($index))
                    || count(array_unique($answer)) !== count($answer)) {
                    $errors[] = 'the correct options are invalid.';
                }
                break;

            case QuizQuestion::NUMBER:
                $number = QuizMarker::wholeNumber($answer);
                if ($number === null || $number < 0 || $number > self::NUMBER_MAX) {
                    $errors[] = 'the answer must be a whole number from 0 to '.self::NUMBER_MAX.'.';
                }
                break;
        }

        return $errors;
    }
}
