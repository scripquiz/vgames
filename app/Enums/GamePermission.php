<?php

namespace App\Enums;

/**
 * Per-game abilities an Admin can hold for a specific game (PLAN.md §3),
 * stored in game_admins.permissions. Super Admins have all of them.
 */
enum GamePermission: string
{
    case Schedule = 'game.schedule';
    case Entries = 'game.entries';
    case Reports = 'game.reports';

    public function label(): string
    {
        return match ($this) {
            self::Schedule => 'Edit schedule and settings',
            self::Entries => 'Moderate scores (edit, flag, delete, recalculate)',
            self::Reports => 'View reports and rounds',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
