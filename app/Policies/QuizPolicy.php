<?php

namespace App\Policies;

use App\Models\Quiz;
use App\Models\User;

/**
 * Only super admins manage quizzes; they pass via Gate::before.
 * Open this up to other admins when more of them join.
 */
class QuizPolicy
{
    public function viewAny(User $user): bool
    {
        return false;
    }

    public function view(User $user, Quiz $quiz): bool
    {
        return false;
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Quiz $quiz): bool
    {
        return false;
    }

    public function delete(User $user, Quiz $quiz): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
