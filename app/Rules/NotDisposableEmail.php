<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/**
 * Rejects throwaway-inbox domains listed in resources/data/disposable-domains.txt
 * (one domain per line; subdomains of a listed domain are rejected too).
 */
class NotDisposableEmail implements ValidationRule
{
    /** @var array<string, true>|null */
    private static ?array $domains = null;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (self::isDisposable((string) $value)) {
            $fail('Please use a permanent email address, not a temporary one.');
        }
    }

    public static function isDisposable(string $email): bool
    {
        $domain = Str::lower(Str::after(trim($email), '@'));
        $parts = explode('.', $domain);

        while (count($parts) >= 2) {
            if (isset(self::list()[implode('.', $parts)])) {
                return true;
            }

            array_shift($parts);
        }

        return false;
    }

    /**
     * @return array<string, true>
     */
    private static function list(): array
    {
        if (self::$domains === null) {
            $lines = file(resource_path('data/disposable-domains.txt'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            self::$domains = array_fill_keys(array_map(fn (string $line): string => Str::lower(trim($line)), $lines), true);
        }

        return self::$domains;
    }
}
