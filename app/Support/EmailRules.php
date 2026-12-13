<?php

namespace App\Support;

use App\Models\User;
use App\Rules\NoEmailTypo;
use App\Rules\NotDisposableEmail;
use Illuminate\Validation\Rule;

/**
 * The checks every email a player gives us must pass: format, a domain that can
 * receive mail (DNS), not a throwaway inbox, no obvious typo, and not taken.
 */
class EmailRules
{
    /**
     * @return array<int, mixed>
     */
    public static function for(?User $ignore = null): array
    {
        $unique = Rule::unique(User::class);

        return [
            'required',
            'string',
            config('auth.email_dns_check', true) ? 'email:rfc,dns' : 'email:rfc',
            'max:255',
            new NotDisposableEmail,
            new NoEmailTypo,
            $ignore ? $unique->ignore($ignore->id) : $unique,
        ];
    }
}
