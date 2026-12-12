<?php

namespace App\Policies;

use App\Models\Message;
use App\Models\User;

/** Any admin may send and review messages. Sent messages are never edited. */
class MessagePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, Message $message): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Message $message): bool
    {
        return false;
    }

    public function delete(User $user, Message $message): bool
    {
        return $user->isAdmin();
    }
}
