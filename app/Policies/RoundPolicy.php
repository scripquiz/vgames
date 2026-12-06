<?php

namespace App\Policies;

use App\Enums\GamePermission;
use App\Models\Round;
use App\Models\User;

/**
 * Rounds are generated from the schedule, never created or deleted by hand.
 * "reports" or "entries" lets an admin see a game's rounds; "entries" lets
 * them finalize or recalculate one.
 */
class RoundPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canForAnyGame(GamePermission::Reports) || $user->canForAnyGame(GamePermission::Entries);
    }

    public function view(User $user, Round $round): bool
    {
        return $user->canForGame($round->game_id, GamePermission::Reports)
            || $user->canForGame($round->game_id, GamePermission::Entries);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Round $round): bool
    {
        return false;
    }

    public function delete(User $user, Round $round): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function finalize(User $user, Round $round): bool
    {
        return $user->canForGame($round->game_id, GamePermission::Entries);
    }

    public function recalculate(User $user, Round $round): bool
    {
        return $user->canForGame($round->game_id, GamePermission::Entries);
    }
}
