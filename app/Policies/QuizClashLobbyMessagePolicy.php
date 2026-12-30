<?php

namespace App\Policies;

use App\Models\QuizClashLobbyMessage;
use App\Models\User;

/**
 * Every admin who can open the panel can manage Quiz Clash lobby messages,
 * the same as the games themselves. They are plain content, so deleting is
 * allowed too.
 */
class QuizClashLobbyMessagePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, QuizClashLobbyMessage $message): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, QuizClashLobbyMessage $message): bool
    {
        return true;
    }

    public function delete(User $user, QuizClashLobbyMessage $message): bool
    {
        return true;
    }

    public function deleteAny(User $user): bool
    {
        return true;
    }
}
