<?php

namespace App\Support;

use App\Models\Game;
use App\Models\PlaySession;
use App\Models\Round;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Counts play attempts per round: by account, or by device for guests. */
class PlayAttempts
{
    /** @return array{0: string, 1: string} salted hashes; raw IPs are never stored */
    public static function fingerprint(Request $request): array
    {
        $salt = (string) config('app.key');

        return [
            hash('sha256', $salt.'|ip|'.$request->ip()),
            hash('sha256', $salt.'|ua|'.(string) $request->userAgent()),
        ];
    }

    /** @return Builder<PlaySession> attempts already used in this round */
    public static function query(Round $round, ?int $userId, string $ipHash, string $uaHash): Builder
    {
        return PlaySession::query()
            ->where('round_id', $round->id)
            ->when(
                $userId,
                fn ($q) => $q->where('user_id', $userId),
                fn ($q) => $q->whereNull('user_id')->where('ip_hash', $ipHash)->where('user_agent_hash', $uaHash),
            );
    }

    public static function left(Round $round, Game $game, Request $request, ?User $user): int
    {
        [$ipHash, $uaHash] = self::fingerprint($request);

        return max(0, $game->attempts_per_round - self::query($round, $user?->id, $ipHash, $uaHash)->count());
    }
}
