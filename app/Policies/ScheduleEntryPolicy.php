<?php

namespace App\Policies;

use App\Enums\GamePermission;
use App\Models\ScheduleEntry;
use App\Models\User;

/** Admins with "schedule" on a game may manage its entries; entries with no game are for super admins. */
class ScheduleEntryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canForAnyGame(GamePermission::Schedule);
    }

    public function view(User $user, ScheduleEntry $entry): bool
    {
        return $this->manages($user, $entry);
    }

    public function create(User $user): bool
    {
        return $user->canForAnyGame(GamePermission::Schedule);
    }

    public function update(User $user, ScheduleEntry $entry): bool
    {
        return $this->manages($user, $entry);
    }

    public function delete(User $user, ScheduleEntry $entry): bool
    {
        return $this->manages($user, $entry);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    private function manages(User $user, ScheduleEntry $entry): bool
    {
        return $entry->game_id === null
            ? $user->isSuperAdmin()
            : $user->canForGame($entry->game_id, GamePermission::Schedule);
    }
}
