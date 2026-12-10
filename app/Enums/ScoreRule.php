<?php

namespace App\Enums;

/** Which of a player's attempts counts for the round. */
enum ScoreRule: string
{
    case Best = 'best';
    case First = 'first';

    public function label(): string
    {
        return match ($this) {
            self::Best => 'Best attempt counts',
            self::First => 'First attempt counts',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Best => 'Best',
            self::First => 'First',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
