<?php

namespace App\Support;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Works out who an admin email goes to. Only users with a verified email address can receive it. */
class EmailAudience
{
    public const INDIVIDUAL = 'individual';

    public const SPECIFIC = 'specific';

    public const PENDING = 'pending';

    public const COUNTRY = 'country';

    public const ALL = 'all';

    public const OPTIONS = [
        self::INDIVIDUAL => 'Individual user',
        self::SPECIFIC => 'Specific users',
        self::PENDING => 'Pending approval',
        self::COUNTRY => 'By country',
        self::ALL => 'All approved users',
    ];

    /**
     * Everyone the audience matches, verified or not.
     *
     * @param  list<int|string>  $userIds
     * @return Builder<User>
     */
    public static function matching(string $audience, array $userIds = [], ?string $countryCode = null): Builder
    {
        $query = User::query();

        return match ($audience) {
            self::INDIVIDUAL, self::SPECIFIC => $query->whereIn('id', $userIds),
            self::PENDING => $query->where('status', UserStatus::Pending->value),
            self::COUNTRY => $query->where('status', UserStatus::Approved->value)->where('country_code', $countryCode ?: '-'),
            default => $query->where('status', UserStatus::Approved->value),
        };
    }

    /**
     * Matching users who can actually be emailed.
     *
     * @param  list<int|string>  $userIds
     * @return Builder<User>
     */
    public static function deliverable(string $audience, array $userIds = [], ?string $countryCode = null): Builder
    {
        $query = self::matching($audience, $userIds, $countryCode)
            ->whereNotNull('email_verified_at')
            ->whereNotIn('status', [UserStatus::Banned->value, UserStatus::Rejected->value]);

        foreach ((array) config('vgames.no_mail_domains', []) as $domain) {
            $query->where('email', 'not like', '%@'.$domain);
        }

        return $query;
    }

    /**
     * Matching users who are left out because they have no verified email.
     *
     * @param  list<int|string>  $userIds
     */
    public static function skippedCount(string $audience, array $userIds = [], ?string $countryCode = null): int
    {
        return self::matching($audience, $userIds, $countryCode)->count()
            - self::deliverable($audience, $userIds, $countryCode)->count();
    }
}
