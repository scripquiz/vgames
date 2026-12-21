<?php

namespace App\Policies;

use App\Models\QuizClashSession;
use App\Models\User;

/**
 * Every admin who can open the panel can manage Quiz Clash games. Deleting a
 * game, and hiding or deleting its results, is for Super Admins only
 * (Gate::before).
 */
class QuizClashSessionPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, QuizClashSession $session): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, QuizClashSession $session): bool
    {
        return true;
    }

    public function delete(User $user, QuizClashSession $session): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function hideFromLeaderboards(User $user): bool
    {
        return false;
    }

    public function deleteResults(User $user): bool
    {
        return false;
    }
}
