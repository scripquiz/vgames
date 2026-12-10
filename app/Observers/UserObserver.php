<?php

namespace App\Observers;

use App\Enums\UserStatus;
use App\Models\User;
use App\Notifications\AccountApprovedNotification;
use App\Services\RoundRanker;

/**
 * Only approved players are ranked (PLAN.md §7 step 15), so a change of
 * approval re-ranks every finalized round the player has scores in.
 */
class UserObserver
{
    public function __construct(private RoundRanker $ranker) {}

    public function updated(User $user): void
    {
        if ($user->wasChanged('status')) {
            $before = $user->getOriginal('status');
            $wasApproved = ($before instanceof UserStatus ? $before : UserStatus::tryFrom((string) $before)) === UserStatus::Approved;

            $wasPending = ($before instanceof UserStatus ? $before : UserStatus::tryFrom((string) $before)) === UserStatus::Pending;

            if ($wasPending && $user->isApproved()) {
                $user->notify(new AccountApprovedNotification);
            }

            if ($wasApproved !== $user->isApproved()) {
                $this->ranker->recalculateForUser($user);

                return;
            }
        }

        if ($user->wasChanged('leaderboard_name')) {
            $this->ranker->forgetLeaderboardsFor($user);
        }
    }

    public function deleted(User $user): void
    {
        if ($user->isApproved()) {
            $this->ranker->recalculateForUser($user);
        }
    }

    public function restored(User $user): void
    {
        $this->deleted($user);
    }
}
