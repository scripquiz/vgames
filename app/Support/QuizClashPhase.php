<?php

namespace App\Support;

use App\Models\QuizClashSession;
use Carbon\CarbonInterface;

/**
 * Where a session is on the clock. Nothing is stored: the same start time
 * always gives the same phase, so no worker is needed to run a game.
 *
 * States: waiting (before the lobby), lobby, question, results, finished.
 * Position is the 1-based question number for the question and results states.
 */
final class QuizClashPhase
{
    /** Extra time after the window closes for answers sent just before it, in ms. */
    public const GRACE_MS = 2000;

    public function __construct(
        public readonly string $state,
        public readonly int $position,
        public readonly int $remainingMs,
        public readonly int $offsetMs,
        public readonly bool $revealed,
    ) {}

    public static function at(QuizClashSession $session, CarbonInterface $now): self
    {
        $elapsed = ((int) $now->getTimestamp() - (int) $session->starts_at->getTimestamp()) * 1000
            + intdiv((int) $now->micro, 1000);

        $lobbyMs = QuizClashSession::LOBBY_MINUTES * 60_000;
        $questionMs = $session->question_seconds * 1000;
        $cycleMs = $session->cycleSeconds() * 1000;

        if ($elapsed < -$lobbyMs) {
            return new self('waiting', 0, -$elapsed - $lobbyMs, 0, false);
        }

        if ($elapsed < 0) {
            return new self('lobby', 0, -$elapsed, 0, false);
        }

        $questionCount = $session->questionCount();

        if ($elapsed >= $cycleMs * $questionCount) {
            return new self('finished', $questionCount, 0, 0, true);
        }

        $position = intdiv($elapsed, $cycleMs) + 1;
        $offset = $elapsed % $cycleMs;

        if ($offset < $questionMs) {
            return new self('question', $position, $questionMs - $offset, $offset, false);
        }

        return new self('results', $position, $cycleMs - $offset, $offset, $offset >= $questionMs + self::GRACE_MS);
    }

    /** Whether an answer for $position can still be accepted (window plus grace). */
    public function acceptsAnswerFor(int $position, QuizClashSession $session): bool
    {
        if ($this->position !== $position) {
            return false;
        }

        return match ($this->state) {
            'question' => true,
            'results' => $this->offsetMs < $session->question_seconds * 1000 + self::GRACE_MS,
            default => false,
        };
    }

    /** Joining stays open from lobby opening until question 4 starts. */
    public function acceptsJoin(): bool
    {
        return match ($this->state) {
            'lobby' => true,
            'question', 'results' => $this->position <= 3,
            default => false,
        };
    }

    /** Whole points for an answer given this many ms after the question opened. */
    public static function pointsFor(int $responseMs, QuizClashSession $session): int
    {
        $remainingSeconds = max(0, $session->question_seconds * 1000 - $responseMs) / 1000;

        return 100 + (int) round($remainingSeconds);
    }
}
