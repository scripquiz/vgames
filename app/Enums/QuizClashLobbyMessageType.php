<?php

namespace App\Enums;

/**
 * Kind of message rotated on the Quiz Clash waiting and lobby screens. The
 * type picks the card's colour and icon; Verse and Quote also show a reference.
 */
enum QuizClashLobbyMessageType: string
{
    case Alert = 'alert';
    case Announcement = 'announcement';
    case Verse = 'verse';
    case Quote = 'quote';
    case Warning = 'warning';

    public function label(): string
    {
        return match ($this) {
            self::Alert => 'Tip',
            self::Announcement => 'Announcement',
            self::Verse => 'Bible verse',
            self::Quote => 'Quote',
            self::Warning => 'Warning',
        };
    }

    /**
     * Filament colour used for the type badge in the admin.
     */
    public function color(): string
    {
        return match ($this) {
            self::Alert => 'warning',
            self::Announcement => 'info',
            self::Verse => 'success',
            self::Quote => 'gray',
            self::Warning => 'danger',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
