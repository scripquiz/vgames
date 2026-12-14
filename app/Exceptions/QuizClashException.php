<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A player-facing refusal (game full, joining closed, late answer, ...).
 * `reason` is a stable machine code the page can react to.
 */
class QuizClashException extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }
}
