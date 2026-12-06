<?php

namespace App\Policies;

use App\Enums\GamePermission;
use App\Models\ScheduleSlot;
use App\Models\User;

/** Admins with "schedule" on a game may manage the weekday slots of that game. */
class ScheduleSlotPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canForAnyGame(GamePermission::Schedule);
    }

    public function view(User $user, ScheduleSlot $slot): bool
    {
        return $user->canForGame($slot->game_id, GamePermission::Schedule);
    }

    public function create(User $user): bool
    {
        return $user->canForAnyGame(GamePermission::Schedule);
    }

    public function update(User $user, ScheduleSlot $slot): bool
    {
        return $user->canForGame($slot->game_id, GamePermission::Schedule);
    }

    public function delete(User $user, ScheduleSlot $slot): bool
    {
        return $user->canForGame($slot->game_id, GamePermission::Schedule);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
