<?php

namespace App\Http\Controllers;

use App\Games\Verifiers\WordleVerifier;
use App\Models\Game;
use App\Models\PlaySession;
use App\Models\Quiz;
use App\Models\QuizQuestion;
use App\Models\Round;
use App\Models\Score;
use App\Models\SlidePicture;
use App\Support\PlayAttempts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The play API (PLAN.md §5, §7 step 13). /start issues a single-use token for
 * one attempt; /submit trades it for a score. The client is never trusted:
 * a player's attempts, timing and (where a verifier exists) the score itself
 * are checked on the server.
 */
class PlayController extends Controller
{
    public function start(Request $request): JsonResponse
    {
        $data = $request->validate(['game' => ['required', 'string', 'max:64']]);

        $user = $request->user();
        if (! $user->hasVerifiedEmail()) {
            return response()->json(['message' => 'Verify your email to play.'], 403);
        }

        $game = Game::query()->where('slug', $data['game'])->enabled()->first();
        $round = $game ? Round::query()->where('game_id', $game->id)->liveAt(now())->orderBy('starts_at')->first() : null;
        if ($round === null) {
            return response()->json(['message' => 'This game is not live right now.'], 404);
        }

        [$ipHash, $uaHash] = PlayAttempts::fingerprint($request);
        $token = Str::random(40);

        $session = DB::transaction(function () use ($round, $game, $user, $ipHash, $uaHash, $token) {
            // Serialise starts for this round so parallel requests can't beat the attempt limit.
            Round::query()->whereKey($round->id)->lockForUpdate()->first();

            if (PlayAttempts::left($round, $game, $user) === 0) {
                return null;
            }

            return PlaySession::query()->create([
                'round_id' => $round->id,
                // Per-attempt layout seed: same words for the round, new letter positions each attempt.
                'seed' => bin2hex(random_bytes(8)),
                'user_id' => $user->id,
                'token_hash' => hash('sha256', $token),
                'started_at' => now(),
                'ip_hash' => $ipHash,
                'user_agent_hash' => $uaHash,
            ]);
        });

        if ($session === null) {
            return response()->json(['message' => 'No attempts left for today\'s round.', 'attempts_left' => 0], 429);
        }

        return response()->json([
            'session_id' => $session->id,
            'token' => $token,
            'seed' => $round->seed,
            'puzzle_id' => $round->puzzle_id,
            'layout_seed' => $session->seed,
            'mode' => 'ranked',
            'config' => $this->liveConfig($game, $round),
            'ends_at' => $round->ends_at->toIso8601String(),
            'attempts_left' => PlayAttempts::left($round, $game, $user),
        ], 201);
    }

    /**
     * The game's config for a Live attempt. Slide Puzzle adds the round's picture
     * (null for older rounds or a deleted picture: the game uses a built-in one).
     *
     * @return array<string, mixed>|object
     */
    private function liveConfig(Game $game, Round $round): array|object
    {
        if ($game->slug !== 'slide-puzzle') {
            return $game->config ?? (object) [];
        }

        $picture = $round->puzzle_id === null ? null : SlidePicture::query()->find($round->puzzle_id);

        return [...($game->config ?? []), 'picture' => $picture?->toGameArray()];
    }

    /**
     * The questions for a quiz attempt, without answers or explanations. Only the
     * owner of an open, unsubmitted session can read them.
     */
    public function questions(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'size:40']]);

        $session = PlaySession::query()
            ->where('token_hash', hash('sha256', $data['token']))
            ->with('round')
            ->first();

        if ($session === null || $session->user_id !== $request->user()->id || $session->submitted_at !== null) {
            return response()->json(['message' => 'Unknown play session.'], 404);
        }

        $round = $session->round;
        if (! $round->game->isEnabled()) {
            return $this->unavailable();
        }
        if (now()->greaterThan($round->ends_at)) {
            return response()->json(['message' => 'This round has closed.'], 410);
        }

        $quiz = $round->puzzle_id ? Quiz::query()->with('questions')->find($round->puzzle_id) : null;
        if ($quiz === null || $quiz->questions->count() !== Quiz::QUESTION_COUNT) {
            return response()->json(['message' => 'This game has no questions.'], 404);
        }

        return response()->json([
            'title' => $quiz->title,
            'subject' => $quiz->subject,
            'questions' => $quiz->questions->map(fn (QuizQuestion $question): array => $question->publicPayload())->values(),
        ]);
    }

    /**
     * Check one Bible Wordle guess for an open attempt. Only the colours come back; the
     * answer and its reference come back once the word is found or the guesses run out.
     */
    public function guess(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'size:40'],
            'guess' => ['required', 'string', 'size:5', 'alpha:ascii'],
        ]);

        $session = PlaySession::query()
            ->where('token_hash', hash('sha256', $data['token']))
            ->with('round.game')
            ->first();

        if ($session === null || $session->user_id !== $request->user()->id || $session->submitted_at !== null) {
            return response()->json(['message' => 'Unknown play session.'], 404);
        }

        $round = $session->round;
        if (! $round->game->isEnabled()) {
            return $this->unavailable();
        }
        if (now()->greaterThan($round->ends_at)) {
            return response()->json(['message' => 'This round has closed.'], 410);
        }

        $verifier = $round->game->verifierInstance();
        if (! $verifier instanceof WordleVerifier) {
            return response()->json(['message' => 'This game does not take guesses.'], 404);
        }

        $state = $verifier->guess((string) $round->seed, (string) $session->seed, $data['guess'], $round->puzzle_id);
        if ($state === null) {
            return response()->json(['message' => 'Not in word list.'], 422);
        }
        if ($state['result'] === []) {
            return response()->json(['message' => 'This game is already over.'] + $state, 409);
        }

        return response()->json($state);
    }

    public function submit(Request $request): JsonResponse
    {
        if (strlen($request->getContent()) > (int) config('vgames.play.max_payload_bytes')) {
            return response()->json(['message' => 'Payload too large.'], 413);
        }

        $data = $request->validate([
            'token' => ['required', 'string', 'size:40'],
            'score' => ['required', 'integer', 'between:-2000000000,2000000000'],
            'duration_ms' => ['required', 'integer', 'min:0', 'max:4000000000'],
            'moves' => ['nullable', 'array'],
        ]);

        $user = $request->user();
        $now = now();

        $session = PlaySession::query()
            ->where('token_hash', hash('sha256', $data['token']))
            ->with('round.game')
            ->first();

        if ($session === null || $session->user_id !== $user->id) {
            return response()->json(['message' => 'Unknown play session.'], 404);
        }

        $round = $session->round;
        $game = $round->game;
        if (! $game->isEnabled()) {
            return $this->unavailable();
        }
        $deadline = $round->ends_at->copy()->addSeconds((int) config('vgames.play.submit_grace_seconds'));
        if ($now->greaterThan($deadline)) {
            return response()->json(['message' => 'This round has closed.'], 410);
        }

        $score = (int) $data['score'];
        $duration = (int) $data['duration_ms'];
        $verified = false;
        $flagReason = null;

        $elapsedMs = (int) $session->started_at->diffInMilliseconds($now, true);
        if ($duration > $elapsedMs + (int) config('vgames.play.duration_tolerance_ms')) {
            $flagReason = "Claimed {$duration}ms but only {$elapsedMs}ms passed since start.";
        }

        if ($verifier = $game->verifierInstance()) {
            $result = $verifier->verify($round, $score, $duration, $data['moves'] ?? null, $session->seed, $elapsedMs);
            $score = $result->score ?? $score;
            $verified = $result->verified;
            if ($result->flag) {
                $flagReason ??= $result->reason ?? 'Failed verification.';
            }
        }

        $saved = DB::transaction(function () use ($session, $round, $user, $score, $duration, $data, $verified, $flagReason, $now) {
            // Single use: only the request that flips submitted_at may write a score.
            $claimed = PlaySession::query()
                ->whereKey($session->id)
                ->whereNull('submitted_at')
                ->update(['submitted_at' => $now]);

            if ($claimed === 0) {
                return null;
            }

            return Score::query()->create([
                'user_id' => $user->id,
                'round_id' => $round->id,
                'play_session_id' => $session->id,
                'score' => $score,
                'duration_ms' => $duration,
                'verified' => $verified,
                'flagged' => $flagReason !== null,
                'flag_reason' => $flagReason !== null ? Str::limit($flagReason, 250) : null,
                'payload' => isset($data['moves']) ? ['moves' => $data['moves']] : null,
            ]);
        });

        if ($saved === null) {
            return response()->json(['message' => 'This attempt was already submitted.'], 409);
        }

        // No rank: places stay private until the round ends and the leaderboard is published.
        return response()->json([
            'score' => $saved->score,
            'duration_ms' => $saved->duration_ms,
            'verified' => $saved->verified,
            'status' => $saved->flagged ? 'under_review' : 'accepted',
            'ranked' => $user->isApproved(),
        ], 201);
    }

    private function unavailable(): JsonResponse
    {
        return response()->json(['message' => 'This game is currently unavailable.'], 404);
    }
}
