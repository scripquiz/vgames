<?php

namespace App\Policies;

use App\Enums\GamePermission;
use App\Models\Score;
use App\Models\User;

/**
 * Score moderation (edit, flag, delete) needs "entries" on the score's game.
 * Moderating many at once is for Super Admins only (Gate::before).
 */
class ScorePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canForAnyGame(GamePermission::Entries);
    }

    public function view(User $user, Score $score): bool
    {
        return $this->moderates($user, $score);
    }

    /** Scores only come from the play API. */
    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Score $score): bool
    {
        return $this->moderates($user, $score);
    }

    public function delete(User $user, Score $score): bool
    {
        return $this->moderates($user, $score);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function flag(User $user, Score $score): bool
    {
        return $this->moderates($user, $score);
    }

    public function moderateMany(User $user): bool
    {
        return false;
    }

    private function moderates(User $user, Score $score): bool
    {
        $gameId = $score->round?->game_id;

        return $gameId !== null && $user->canForGame($gameId, GamePermission::Entries);
    }
}
