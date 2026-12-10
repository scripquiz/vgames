<?php

namespace App\Enums;

/** Whether a higher score (desc) or a lower score (asc, e.g. time or moves) wins. */
enum SortDirection: string
{
    case Desc = 'desc';
    case Asc = 'asc';

    public function label(): string
    {
        return match ($this) {
            self::Desc => 'Higher score wins',
            self::Asc => 'Lower score wins',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Desc => 'Higher',
            self::Asc => 'Lower',
        };
    }

    /** True if $a ranks ahead of $b on score alone. */
    public function better(int $a, int $b): bool
    {
        return $this === self::Desc ? $a > $b : $a < $b;
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
