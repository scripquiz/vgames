<?php

namespace App\Enums;

enum UserStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Banned = 'banned';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Approved => 'success',
            self::Rejected => 'gray',
            self::Banned => 'danger',
        };
    }

    /** Rejected and banned users cannot sign in. */
    public function canLogin(): bool
    {
        return in_array($this, [self::Pending, self::Approved], true);
    }

    /** Explains why sign-in is blocked for this status. */
    public function loginBlockedMessage(): string
    {
        return match ($this) {
            self::Banned => 'Your account has been suspended and you can’t sign in. Contact support if you believe this is an error.',
            self::Rejected => 'Your registration was declined, so you can’t sign in with this account. Contact support if you believe this is an error.',
            default => 'This account cannot sign in. Please contact support.',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
