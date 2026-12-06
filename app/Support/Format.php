<?php

namespace App\Support;

use Carbon\CarbonInterface;

/** Small display helpers shared by the public views. */
class Format
{
    /** 83450 → "1:23.45" (m:ss.cc), 9450 → "9.45s". */
    public static function duration(int $ms): string
    {
        $centis = intdiv($ms % 1000, 10);
        $seconds = intdiv($ms, 1000);

        if ($seconds < 60) {
            return sprintf('%d.%02ds', $seconds, $centis);
        }

        return sprintf('%d:%02d.%02d', intdiv($seconds, 60), $seconds % 60, $centis);
    }

    /** A moment in the site timezone, e.g. "6 Dec, 6:00 PM IST". */
    public static function local(CarbonInterface $moment, string $format = 'j M, g:i A'): string
    {
        return $moment->copy()->setTimezone(config('vgames.site_timezone'))->format($format).' IST';
    }
}
