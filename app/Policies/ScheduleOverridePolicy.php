<?php

namespace App\Policies;

use App\Enums\GamePermission;
use App\Models\ScheduleOverride;
use App\Models\User;

/**
 * Admins with "schedule" on a game may manage overrides that run that game.
 * A "no game" override (game_id null) affects every game, so only super
 * admins (via Gate::before) may touch it.
 */
class ScheduleOverridePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canForAnyGame(GamePermission::Schedule);
    }

    public function view(User $user, ScheduleOverride $override): bool
    {
        return $this->owns($user, $override);
    }

    public function create(User $user): bool
    {
        return $user->canForAnyGame(GamePermission::Schedule);
    }

    public function update(User $user, ScheduleOverride $override): bool
    {
        return $this->owns($user, $override);
    }

    public function delete(User $user, ScheduleOverride $override): bool
    {
        return $this->owns($user, $override);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    private function owns(User $user, ScheduleOverride $override): bool
    {
        return $override->game_id !== null
            && $user->canForGame($override->game_id, GamePermission::Schedule);
    }
}
