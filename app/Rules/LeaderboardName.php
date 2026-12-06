<?php

namespace App\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/**
 * Leaderboard name: 3–30 chars of letters, digits, space, underscore, dot or dash;
 * unique case-insensitively (also enforced by MySQL *_ci collation) and profanity-checked.
 */
class LeaderboardName implements ValidationRule
{
    public function __construct(private ?int $ignoreUserId = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $name = trim((string) $value);

        if (! preg_match('/^[\pL\pM\pN _.\-]{3,30}$/u', $name)) {
            $fail('The leaderboard name must be 3–30 letters, numbers, spaces, dots, dashes or underscores.');

            return;
        }

        if (self::isProfane($name)) {
            $fail('That leaderboard name is not allowed.');

            return;
        }

        $taken = User::withTrashed()
            ->whereRaw('LOWER(leaderboard_name) = ?', [Str::lower($name)])
            ->when($this->ignoreUserId, fn ($q) => $q->whereKeyNot($this->ignoreUserId))
            ->exists();

        if ($taken) {
            $fail('That leaderboard name is already taken.');
        }
    }

    public static function isProfane(string $name): bool
    {
        // Normalise common substitutions and strip separators so "b.a.d" and "b4d" are caught.
        $normalised = strtr(Str::lower($name), ['0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't', '@' => 'a', '$' => 's']);
        $compact = preg_replace('/[^a-z]/', '', $normalised);

        foreach (config('vgames.profanity', []) as $word) {
            $word = Str::lower(trim($word));
            if ($word !== '' && str_contains($compact, $word)) {
                return true;
            }
        }

        return false;
    }
}
