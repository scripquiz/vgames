<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/**
 * Catches a likely typo in a popular email domain (e.g. "gamil.com") and asks
 * "Did you mean …?". Domains that are themselves popular are never flagged.
 */
class NoEmailTypo implements ValidationRule
{
    /** @var list<string> */
    public const POPULAR_DOMAINS = [
        'gmail.com', 'yahoo.com', 'yahoo.co.in', 'yahoo.in', 'outlook.com', 'hotmail.com',
        'live.com', 'mail.com', 'icloud.com', 'rediffmail.com', 'protonmail.com', 'aol.com', 'msn.com',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $suggestion = self::suggest((string) $value);

        if ($suggestion !== null) {
            $fail("Did you mean {$suggestion}? Please check your email address.");
        }
    }

    public static function suggest(string $email): ?string
    {
        $email = Str::lower(trim($email));

        if (substr_count($email, '@') !== 1) {
            return null;
        }

        [$local, $domain] = explode('@', $email);

        if ($local === '' || in_array($domain, self::POPULAR_DOMAINS, true)) {
            return null;
        }

        $best = null;
        $bestDistance = 3;

        foreach (self::POPULAR_DOMAINS as $popular) {
            $distance = levenshtein($domain, $popular);
            $limit = strlen($popular) >= 9 ? 2 : 1;

            if ($distance <= $limit && $distance < $bestDistance) {
                $best = $popular;
                $bestDistance = $distance;
            }
        }

        return $best === null ? null : "{$local}@{$best}";
    }
}
