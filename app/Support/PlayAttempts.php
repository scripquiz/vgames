<?php

namespace App\Support;

use App\Models\Game;
use App\Models\PlaySession;
use App\Models\Round;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Counts a player's attempts per round. Practice is not counted. */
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
    public static function query(Round $round, User $user): Builder
    {
        return PlaySession::query()
            ->where('round_id', $round->id)
            ->where('user_id', $user->id);
    }

    public static function left(Round $round, Game $game, User $user): int
    {
        return max(0, $game->attempts_per_round - self::query($round, $user)->count());
    }
}
