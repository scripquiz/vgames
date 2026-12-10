<?php

namespace App\Enums;

/** When a game's Practice mode is offered to players. */
enum PracticeAvailability: string
{
    case Always = 'always';
    case AfterRound = 'after_round';
    case Off = 'off';

    public function label(): string
    {
        return match ($this) {
            self::Always => 'Always available',
            self::AfterRound => 'Hide during live',
            self::Off => 'Never available',
        };
    }

    /** One-letter code for compact admin tables. */
    public function shortLabel(): string
    {
        return match ($this) {
            self::Always => 'A',
            self::AfterRound => 'H',
            self::Off => 'N',
        };
    }

    /** Whether Practice is open, given whether one of the game's rounds is live right now. */
    public function isOpen(bool $roundIsLive): bool
    {
        return match ($this) {
            self::Always => true,
            self::AfterRound => ! $roundIsLive,
            self::Off => false,
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
