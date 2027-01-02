<?php

namespace App\Enums;

/**
 * How a Quiz Clash question is answered. Choice and TrueFalse pick one option;
 * Order asks the player to tap all four items into their correct sequence;
 * PickAll has one to four correct options and scores only an exact match;
 * MatchPairs pairs four left items with their right sides, all or nothing.
 */
enum QuizClashQuestionType: string
{
    case Choice = 'choice';
    case TrueFalse = 'true_false';
    case Order = 'order';
    case PickAll = 'pick_all';
    case MatchPairs = 'match';

    /** Number of items an order question always has. */
    public const ORDER_ITEMS = 4;

    /** Number of pairs a match question always has. */
    public const MATCH_PAIRS = 4;

    public function label(): string
    {
        return match ($this) {
            self::Choice => 'Multiple choice',
            self::TrueFalse => 'True / False',
            self::Order => 'Put in order',
            self::PickAll => 'Pick all that apply',
            self::MatchPairs => 'Match the pairs',
        };
    }

    public function optionCount(): int
    {
        return $this === self::TrueFalse ? 2 : 4;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
