<?php

namespace App\Enums;

/**
 * How a Quiz Clash question is answered. Choice and TrueFalse pick one option;
 * Order asks the player to tap all four items into their correct sequence.
 */
enum QuizClashQuestionType: string
{
    case Choice = 'choice';
    case TrueFalse = 'true_false';
    case Order = 'order';

    /** Number of items an order question always has. */
    public const ORDER_ITEMS = 4;

    public function label(): string
    {
        return match ($this) {
            self::Choice => 'Multiple choice',
            self::TrueFalse => 'True / False',
            self::Order => 'Put in order',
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
