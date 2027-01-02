<?php

namespace App\Services;

use App\Enums\QuizClashQuestionType;
use App\Enums\QuizClashStatus;
use App\Exceptions\QuizClashException;
use App\Models\QuizClashAnswer;
use App\Models\QuizClashLeave;
use App\Models\QuizClashPlayer;
use App\Models\QuizClashSession;
use App\Models\User;
use App\Support\QuizClashPhase;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Runs Quiz Clash without any background process: every method works out the
 * phase from the clock, so a request is the only thing that ever moves a game.
 */
class QuizClashEngine
{
    /** How long after the last answer window a finished game stays on the page. */
    public const LINGER_MINUTES = 10;

    /** Shown when a player answers a question they left the page during. */
    public const LEFT_MESSAGE = 'You left the game during this question — 0 points for this one.';

    /**
     * The session the page should show: the running one, else the next one.
     * A game that just ended stays visible for LINGER_MINUTES, unless the next game's lobby opens first.
     */
    public function currentSession(?CarbonInterface $now = null): ?QuizClashSession
    {
        $now ??= now();

        $candidates = QuizClashSession::query()
            ->where('status', '!=', QuizClashStatus::Cancelled)
            ->where('starts_at', '>', $now->copy()->subHours(2))
            ->withCount('questions')
            ->orderBy('starts_at')
            ->get()
            ->filter(fn (QuizClashSession $s) => $s->endsAt()->copy()->addMinutes(self::LINGER_MINUTES)->greaterThan($now));

        return $candidates->last(fn (QuizClashSession $s) => $now->greaterThanOrEqualTo($s->lobbyOpensAt()))
            ?? $candidates->first();
    }

    /**
     * The newest finished game, whose results stay up until the next game
     * starts. Hidden games are returned too: callers decide what to show.
     */
    public function latestResultsSession(?CarbonInterface $now = null): ?QuizClashSession
    {
        $now ??= now();

        $session = QuizClashSession::query()
            ->where('status', QuizClashStatus::Finished)
            ->orderByDesc('starts_at')
            ->first();

        if ($session === null) {
            return null;
        }

        $nextHasStarted = QuizClashSession::query()
            ->where('status', '!=', QuizClashStatus::Cancelled)
            ->where('starts_at', '>', $session->starts_at)
            ->where('starts_at', '<=', $now)
            ->exists();

        return $nextHasStarted ? null : $session;
    }

    /**
     * The ranked players of a game who scored, best first.
     *
     * @return list<array{rank: int, name: string, score: int, total_ms: int}>
     */
    public function rankedRows(QuizClashSession $session, ?int $limit = null): array
    {
        return $session->players()
            ->with('user:id,leaderboard_name')
            ->whereNotNull('rank')
            ->where('score', '>', 0)
            ->orderBy('rank')
            ->when($limit !== null, fn ($query) => $query->limit($limit))
            ->get()
            ->map(fn (QuizClashPlayer $player): array => [
                'rank' => (int) $player->rank,
                'name' => (string) ($player->user?->leaderboard_name ?? 'Player'),
                'score' => (int) $player->score,
                'total_ms' => (int) $player->total_ms,
            ])
            ->values()
            ->all();
    }

    public function playerFor(QuizClashSession $session, User $user): ?QuizClashPlayer
    {
        return QuizClashPlayer::query()
            ->where('quiz_clash_session_id', $session->id)
            ->where('user_id', $user->id)
            ->first();
    }

    public function playerCount(QuizClashSession $session): int
    {
        return QuizClashPlayer::query()->where('quiz_clash_session_id', $session->id)->count();
    }

    /**
     * Take a seat. Idempotent: a returning player keeps the seat they have.
     *
     * @throws QuizClashException
     */
    public function join(QuizClashSession $session, User $user, ?CarbonInterface $now = null): QuizClashPlayer
    {
        $now ??= now();

        if ($existing = $this->playerFor($session, $user)) {
            return $existing;
        }

        if ($session->status !== QuizClashStatus::Scheduled || ! QuizClashPhase::at($session, $now)->acceptsJoin()) {
            throw new QuizClashException('closed', 'Joining is closed for this game.');
        }

        return DB::transaction(function () use ($session, $user, $now): QuizClashPlayer {
            // Serialises seat-taking for this session so the 101st never gets in.
            QuizClashSession::query()->whereKey($session->id)->lockForUpdate()->first();

            if ($existing = $this->playerFor($session, $user)) {
                return $existing;
            }

            if ($this->playerCount($session) >= $session->max_players) {
                throw new QuizClashException('full', 'Game full.', 409);
            }

            return QuizClashPlayer::create([
                'quiz_clash_session_id' => $session->id,
                'user_id' => $user->id,
                'joined_at' => $now,
            ]);
        });
    }

    /**
     * Record a player's one answer for a question. The first answer is final.
     * Choice and true/false questions take $choice; order questions take $order,
     * the item indexes as tapped, and score only when every item is in place.
     * Pick-all questions also take $order, as the ticked options, and score only
     * when they are exactly the correct set. Match questions take $order as the
     * right side chosen for each left item, and score only when all pairs are right.
     *
     * @param  list<int>|null  $order
     * @return array{points: int} Never says whether the answer was right.
     *
     * @throws QuizClashException
     */
    public function answer(QuizClashSession $session, QuizClashPlayer $player, int $position, ?int $choice, ?CarbonInterface $now = null, ?array $order = null, bool $left = false): array
    {
        $now ??= now();
        $phase = QuizClashPhase::at($session, $now);

        if ($session->status !== QuizClashStatus::Scheduled || ! $phase->acceptsAnswerFor($position, $session)) {
            throw new QuizClashException('late', 'This question is closed.');
        }

        if ($left) {
            $this->leave($session, $player, $position, $now);
        }

        if ($this->hasLeft($player, $position)) {
            throw new QuizClashException('left', self::LEFT_MESSAGE, 409);
        }

        $question = $session->questions()->where('position', $position)->first();
        if ($question === null) {
            throw new QuizClashException('invalid', 'Pick one of the options.');
        }

        $isOrder = $question->type === QuizClashQuestionType::Order;
        $isPickAll = $question->type === QuizClashQuestionType::PickAll;
        $isMatch = $question->type === QuizClashQuestionType::MatchPairs;
        $itemCount = count($question->options);

        if ($isPickAll) {
            $picks = $order === null ? [] : array_map('intval', array_values($order));
            $unique = array_values(array_unique($picks));
            sort($unique);
            if ($unique === [] || count($unique) !== count($picks) || $unique[0] < 0 || end($unique) >= $itemCount) {
                throw new QuizClashException('invalid', 'Pick at least one option.');
            }
            $order = $unique;
            $choice = 0;
        } elseif ($isOrder || $isMatch) {
            $order = $order === null ? null : array_map('intval', array_values($order));
            $sorted = $order ?? [];
            sort($sorted);
            if ($order === null || $sorted !== range(0, $itemCount - 1)) {
                throw new QuizClashException('invalid', $isMatch ? 'Match all '.$itemCount.' pairs.' : 'Put all items in order.');
            }
            $choice = 0;
        } elseif ($choice === null || $choice < 0 || $choice >= $itemCount) {
            throw new QuizClashException('invalid', 'Pick one of the options.');
        }

        $isCorrect = match (true) {
            $isPickAll => $question->isCorrectSelection($order),
            $isOrder => $question->isCorrectOrder($order),
            $isMatch => $question->isCorrectMatching($order),
            default => $choice === $question->correct_index,
        };
        $sequence = $isOrder || $isPickAll || $isMatch ? $order : null;
        $responseMs = min($phase->offsetMs, $session->question_seconds * 1000);
        $points = $isCorrect ? QuizClashPhase::pointsFor($responseMs, $session) : 0;

        try {
            DB::transaction(function () use ($session, $player, $position, $choice, $sequence, $responseMs, $points): void {
                QuizClashAnswer::create([
                    'quiz_clash_session_id' => $session->id,
                    'quiz_clash_player_id' => $player->id,
                    'position' => $position,
                    'choice' => $choice,
                    'sequence' => $sequence,
                    'response_ms' => $responseMs,
                    'points' => $points,
                ]);

                if ($points > 0) {
                    QuizClashPlayer::query()->whereKey($player->id)->update([
                        'score' => DB::raw('score + '.$points),
                        'total_ms' => DB::raw('total_ms + '.$responseMs),
                    ]);
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw new QuizClashException('duplicate', 'You already answered this question.', 409);
        }

        return ['points' => $points];
    }

    /**
     * Note that a player left the page while a question was open and before
     * answering it, which locks that question at 0 points. Ignored once the
     * question is closed or answered, and a second leave changes nothing.
     *
     * @return bool Whether the question is now locked for the player.
     */
    public function leave(QuizClashSession $session, QuizClashPlayer $player, int $position, ?CarbonInterface $now = null): bool
    {
        $now ??= now();

        if ($session->status !== QuizClashStatus::Scheduled || ! QuizClashPhase::at($session, $now)->acceptsAnswerFor($position, $session)) {
            return false;
        }

        $answered = QuizClashAnswer::query()
            ->where('quiz_clash_player_id', $player->id)
            ->where('position', $position)
            ->exists();

        if ($answered) {
            return false;
        }

        try {
            QuizClashLeave::firstOrCreate([
                'quiz_clash_player_id' => $player->id,
                'position' => $position,
            ], [
                'quiz_clash_session_id' => $session->id,
            ]);
        } catch (UniqueConstraintViolationException) {
            // A parallel request recorded the same leave first.
        }

        return true;
    }

    public function hasLeft(QuizClashPlayer $player, int $position): bool
    {
        return QuizClashLeave::query()
            ->where('quiz_clash_player_id', $player->id)
            ->where('position', $position)
            ->exists();
    }

    /**
     * Ranked standings after question $position, computed once and cached.
     * Order: score desc, total correct-answer time asc, join time asc, id asc,
     * so every player gets a unique, stable rank.
     *
     * @return list<array{id: int, user_id: int, name: string, score: int, rank: int}>
     */
    public function standings(QuizClashSession $session, int $position): array
    {
        return Cache::remember($this->standingsKey($session, $position), now()->addHour(), fn () => $this->computeStandings($session));
    }

    /** Drop the cached standings of every question, after a game's results are deleted. */
    public function forgetStandings(QuizClashSession $session): void
    {
        foreach (range(1, QuizClashSession::MAX_QUESTIONS) as $position) {
            Cache::forget($this->standingsKey($session, $position));
        }
    }

    private function standingsKey(QuizClashSession $session, int $position): string
    {
        return "quiz-clash:{$session->id}:standings:{$position}";
    }

    /**
     * @return list<array{id: int, user_id: int, name: string, score: int, rank: int}>
     */
    public function computeStandings(QuizClashSession $session): array
    {
        return QuizClashPlayer::query()
            ->with('user:id,leaderboard_name')
            ->where('quiz_clash_session_id', $session->id)
            ->orderByDesc('score')
            ->orderBy('total_ms')
            ->orderBy('joined_at')
            ->orderBy('id')
            ->get()
            ->values()
            ->map(fn (QuizClashPlayer $p, int $i) => [
                'id' => $p->id,
                'user_id' => $p->user_id,
                'name' => (string) ($p->user?->leaderboard_name ?? 'Player'),
                'score' => $p->score,
                'rank' => $i + 1,
            ])
            ->all();
    }

    /**
     * Mark ended sessions finished and store the final ranks.
     *
     * @return int sessions finalised
     */
    public function finishDueSessions(?CarbonInterface $now = null): int
    {
        $now ??= now();
        $count = 0;

        QuizClashSession::query()
            ->where('status', QuizClashStatus::Scheduled)
            ->get()
            ->filter(fn (QuizClashSession $s) => QuizClashPhase::at($s, $now)->state === 'finished' && $s->endsAt()->addSeconds(QuizClashPhase::GRACE_MS / 1000)->lessThanOrEqualTo($now))
            ->each(function (QuizClashSession $session) use ($now, &$count): void {
                $standings = $this->computeStandings($session);

                DB::transaction(function () use ($session, $standings, $now): void {
                    foreach ($standings as $row) {
                        QuizClashPlayer::query()->whereKey($row['id'])->update(['rank' => $row['rank']]);
                    }
                    $session->update(['status' => QuizClashStatus::Finished, 'finished_at' => $now]);
                });

                Cache::put($this->standingsKey($session, $session->questionCount()), $standings, now()->addHour());
                $count++;
            });

        return $count;
    }
}
