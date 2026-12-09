<?php

namespace App\Support;

/**
 * Turns the status keys Fortify flashes into readable messages. Password-reset
 * statuses are already translated sentences and pass through unchanged.
 */
class StatusMessages
{
    private const MESSAGES = [
        'verification-link-sent' => 'A new verification link has been sent to your email address.',
        'email-verified' => 'Your email has been verified. Thank you!',
        'profile-information-updated' => 'Your profile has been updated.',
        'password-updated' => 'Your password has been updated.',
        'account-deleted' => 'Your account has been deleted.',
    ];

    public static function for(string $status): string
    {
        return self::MESSAGES[$status] ?? $status;
    }
}
