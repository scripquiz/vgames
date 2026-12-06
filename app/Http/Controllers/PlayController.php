<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\PlaySession;
use App\Models\Round;
use App\Models\Score;
use App\Services\RoundRanker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The play API (PLAN.md §5, §7 step 13). /start issues a single-use token for
 * one attempt; /submit trades it for a score. The client is never trusted:
 * attempts, timing and (where a verifier exists) the score itself are checked
 * on the server.
 */
class PlayController extends Controller
{
    public function start(Request $request): JsonResponse
    {
        $data = $request->validate(['game' => ['required', 'string', 'max:64']]);

        $user = $request->user();
        if ($user && ! $user->hasVerifiedEmail()) {
            return response()->json(['message' => 'Verify your email to play.'], 403);
        }

        $game = Game::query()->where('slug', $data['game'])->where('active', true)->first();
        $round = $game ? Round::query()->where('game_id', $game->id)->liveAt(now())->first() : null;
        if ($round === null) {
            return response()->json(['message' => 'This game is not live right now.'], 404);
        }

        [$ipHash, $uaHash] = $this->fingerprint($request);
        $token = Str::random(40);

        $session = DB::transaction(function () use ($round, $game, $user, $ipHash, $uaHash, $token) {
            // Serialise starts for this round so parallel requests can't beat the attempt limit.
            Round::query()->whereKey($round->id)->lockForUpdate()->first();

            if ($this->attemptsQuery($round, $user?->id, $ipHash, $uaHash)->count() >= $game->attempts_per_round) {
                return null;
            }

            return PlaySession::query()->create([
                'round_id' => $round->id,
                'user_id' => $user?->id,
                'token_hash' => hash('sha256', $token),
                'started_at' => now(),
                'ip_hash' => $ipHash,
                'user_agent_hash' => $uaHash,
            ]);
        });

        if ($session === null) {
            return response()->json(['message' => 'No attempts left for today\'s round.', 'attempts_left' => 0], 429);
        }

        $used = $this->attemptsQuery($round, $user?->id, $ipHash, $uaHash)->count();

        return response()->json([
            'session_id' => $session->id,
            'token' => $token,
            'seed' => $round->seed,
            'mode' => $user?->isApproved() ? 'ranked' : 'guest',
            'config' => $game->config ?? (object) [],
            'ends_at' => $round->ends_at->toIso8601String(),
            'attempts_left' => max(0, $game->attempts_per_round - $used),
        ], 201);
    }

    public function submit(Request $request, RoundRanker $ranker): JsonResponse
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

        if ($session === null || $session->user_id !== $user?->id) {
            return response()->json(['message' => 'Unknown play session.'], 404);
        }

        $round = $session->round;
        $game = $round->game;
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
            $result = $verifier->verify($round, $score, $duration, $data['moves'] ?? null);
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
                'round_id' => $round->id,
                'user_id' => $user?->id,
                'play_session_id' => $session->id,
                'score' => $score,
                'duration_ms' => $duration,
                'payload' => isset($data['moves']) ? ['moves' => $data['moves']] : null,
                'verified' => $verified,
                'flagged' => $flagReason !== null,
                'flag_reason' => $flagReason !== null ? Str::limit($flagReason, 250) : null,
            ]);
        });

        if ($saved === null) {
            return response()->json(['message' => 'This attempt was already submitted.'], 409);
        }

        $ranked = (bool) $user?->isApproved();

        return response()->json([
            'score' => $saved->score,
            'duration_ms' => $saved->duration_ms,
            'verified' => $saved->verified,
            'status' => $saved->flagged ? 'under_review' : 'accepted',
            'ranked' => $ranked,
            // Approved players see their place; everyone else sees where they would be.
            'rank' => $saved->flagged ? null : $ranker->provisionalRank($round, $saved),
        ], 201);
    }

    /** Attempts already used in this round: by account, or by device for guests. */
    private function attemptsQuery(Round $round, ?int $userId, string $ipHash, string $uaHash)
    {
        return PlaySession::query()
            ->where('round_id', $round->id)
            ->when(
                $userId,
                fn ($q) => $q->where('user_id', $userId),
                fn ($q) => $q->whereNull('user_id')->where('ip_hash', $ipHash)->where('user_agent_hash', $uaHash),
            );
    }

    /** @return array{0: string, 1: string} salted hashes; raw IPs are never stored */
    private function fingerprint(Request $request): array
    {
        $salt = (string) config('app.key');

        return [
            hash('sha256', $salt.'|ip|'.$request->ip()),
            hash('sha256', $salt.'|ua|'.(string) $request->userAgent()),
        ];
    }
}
