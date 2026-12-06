<?php

namespace App\Enums;

/**
 * Round state. Scheduled / live / ended are derived from the clock
 * (Round::state()); only "finalized" is written by rounds:finalize.
 */
enum RoundStatus: string
{
    case Scheduled = 'scheduled';
    case Live = 'live';
    case Ended = 'ended';
    case Finalized = 'finalized';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Scheduled => 'gray',
            self::Live => 'success',
            self::Ended => 'warning',
            self::Finalized => 'info',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
