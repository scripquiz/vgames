<?php

namespace App\Enums;

use Carbon\CarbonInterface;

enum OverallPeriod: string
{
    case Week = 'week';
    case Month = 'month';
    case All = 'all';

    /** Period key for a moment, in the site timezone (ISO week, calendar month). */
    public function keyFor(CarbonInterface $moment): string
    {
        $local = $moment->copy()->setTimezone(config('vgames.site_timezone'));

        return match ($this) {
            self::Week => $local->format('o-\WW'),
            self::Month => $local->format('Y-m'),
            self::All => 'all',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Week => 'This week',
            self::Month => 'This month',
            self::All => 'All time',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Week => 'Week',
            self::Month => 'Month',
            self::All => 'All',
        };
    }
}
