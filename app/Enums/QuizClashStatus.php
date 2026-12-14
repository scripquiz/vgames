<?php

namespace App\Enums;

/**
 * Stored state of a Quiz Clash session. Whether a scheduled session is in its
 * lobby, mid-game or over is derived from the clock (QuizClashPhase).
 */
enum QuizClashStatus: string
{
    case Scheduled = 'scheduled';
    case Cancelled = 'cancelled';
    case Finished = 'finished';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Scheduled => 'info',
            self::Cancelled => 'gray',
            self::Finished => 'success',
        };
    }
}
