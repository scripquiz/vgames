<?php

namespace App\Games\Verifiers;

use App\Games\Contracts\Verifier;
use App\Games\QuizMarker;
use App\Games\VerificationResult;
use App\Models\Quiz;
use App\Models\Round;

/**
 * Tamil Quiz (Bible): the round's puzzle_id is a Quiz. The client sends one move per question,
 * in order, as ['q' => position, 'a' => response|null, 't' => ms spent on it, optional 's' => true when it was skipped first]. The score is
 * recomputed here from the stored answer key by QuizMarker; the claimed score only has to
 * not exceed it.
 */
class TamilQuizVerifier implements Verifier
{
    /** Nobody reads a question and answers it faster than this. */
    public const MIN_MS_PER_QUESTION = 500;

    /** Allowed past a question's own time limit (client timer drift, rendering). */
    public const QUESTION_SLACK_MS = 2000;

    public const LATE_SUBMIT_GRACE_MS = 15000;

    public function verify(Round $round, int $score, int $durationMs, ?array $moves, ?string $layoutSeed = null, ?int $elapsedMs = null): VerificationResult
    {
        $quiz = $round->puzzle_id === null ? null : Quiz::query()->with('questions')->find($round->puzzle_id);
        if ($quiz === null || $quiz->questions->count() !== Quiz::QUESTION_COUNT) {
            return VerificationResult::flag('The round has no complete quiz.');
        }

        $moves ??= [];
        if (count($moves) !== Quiz::QUESTION_COUNT || ! array_is_list($moves)) {
            return VerificationResult::flag('Expected one answer per question.');
        }

        $totalAllowedMs = $quiz->questions->sum(fn ($question): int => $question->secondsAllowed() * 1000);
        if ($elapsedMs !== null && $elapsedMs > $totalAllowedMs + self::LATE_SUBMIT_GRACE_MS) {
            return VerificationResult::flag("Submitted {$elapsedMs}ms after start, past the time allowed.");
        }

        $points = 0;
        $spentMs = 0;
        foreach ($quiz->questions->values() as $i => $question) {
            $label = 'Question '.($i + 1);
            $move = $moves[$i];
            $t = is_array($move) ? ($move['t'] ?? null) : null;
            if (! is_array($move) || ($move['q'] ?? null) !== $question->position || ! is_int($t) || $t < 0) {
                return VerificationResult::flag("{$label} has a malformed answer.");
            }
            if ($t > $question->secondsAllowed() * 1000 + self::QUESTION_SLACK_MS) {
                return VerificationResult::flag("{$label} took longer than its time limit.");
            }

            $response = $move['a'] ?? null;
            if ($response !== null && $t < self::MIN_MS_PER_QUESTION) {
                return VerificationResult::flag("{$label} was answered in {$t}ms.");
            }
            $spentMs += $t;

            $skipped = $move['s'] ?? false;
            if (! is_bool($skipped)) {
                return VerificationResult::flag("{$label} has a malformed answer.");
            }

            $points += $response === null ? 0 : QuizMarker::points($question, $response, $t, $skipped);
        }

        if ($spentMs > $durationMs) {
            return VerificationResult::flag('Question times add up to more than the round took.');
        }
        if ($score > $points) {
            return VerificationResult::flag("Claimed {$score} points but the answers earn {$points}.");
        }

        return VerificationResult::verified($points);
    }

    /** @return list<int> */
    public function livePuzzleIds(): array
    {
        return Quiz::playableIds();
    }

    public function puzzleKey(string $seed, ?int $puzzleId = null): string
    {
        return 'quiz-'.($puzzleId ?? 0);
    }
}
