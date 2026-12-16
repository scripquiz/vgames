<?php

namespace App\Enums;

enum NoteReason: string
{
    case EmailNotVerified = 'email_not_verified';
    case NoEmail = 'no_email';
    case CannotVerifyEmail = 'cannot_verify_email';
    case ForgotPassword = 'forgot_password';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::EmailNotVerified => 'Email not verified',
            self::NoEmail => 'No email',
            self::CannotVerifyEmail => 'Cannot verify email',
            self::ForgotPassword => 'Forgot password',
            self::Other => 'Other',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $reason): array => [$reason->value => $reason->label()])->all();
    }
}
