<?php

namespace App\Policies;

use App\Models\Game;
use App\Models\User;

/**
 * Only super admins create, edit or delete games and assign game admins;
 * they pass via Gate::before. Every admin may see the game list.
 */
class GamePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, Game $game): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Game $game): bool
    {
        return false;
    }

    public function delete(User $user, Game $game): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
