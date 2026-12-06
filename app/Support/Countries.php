<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use libphonenumber\PhoneNumberUtil;
use Locale;

/**
 * ISO 3166-1 alpha-2 countries that libphonenumber can validate, with English names
 * (via ext-intl when available) and dialling codes.
 */
class Countries
{
    /** @return array<string, string> code => "India (+91)", sorted by name, India first */
    public static function options(): array
    {
        return Cache::rememberForever('vgames.countries.options', function () {
            $util = PhoneNumberUtil::getInstance();
            $list = [];

            foreach ($util->getSupportedRegions() as $code) {
                $list[$code] = self::name($code).' (+'.$util->getCountryCodeForRegion($code).')';
            }

            asort($list, SORT_NATURAL | SORT_FLAG_CASE);

            return ['IN' => $list['IN']] + $list;
        });
    }

    /** @return array<int, string> */
    public static function codes(): array
    {
        return array_keys(self::options());
    }

    public static function name(string $code): string
    {
        if (class_exists(Locale::class)) {
            $name = Locale::getDisplayRegion('-'.$code, 'en');
            if ($name !== '' && $name !== $code) {
                return $name;
            }
        }

        return $code;
    }
}
