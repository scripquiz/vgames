<?php

namespace App\Policies;

use App\Enums\GamePermission;
use App\Models\Round;
use App\Models\User;

/**
 * Rounds are generated from the schedule, never created by hand.
 * "reports" or "entries" lets an admin see a game's rounds; "entries" lets
 * them finalize, recalculate, delete one with its data, or pick its quiz or Slide Puzzle picture.
 * Resetting or hiding leaderboards, and seeing or changing a Wordle round's word,
 * is for Super Admins only (Gate::before).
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

    public function deleteWithData(User $user, Round $round): bool
    {
        return $user->canForGame($round->game_id, GamePermission::Entries);
    }

    public function setQuiz(User $user, Round $round): bool
    {
        return $user->canForGame($round->game_id, GamePermission::Entries);
    }

    public function setPicture(User $user, Round $round): bool
    {
        return $user->canForGame($round->game_id, GamePermission::Entries);
    }

    public function viewWord(User $user, Round $round): bool
    {
        return false;
    }

    public function setWord(User $user, Round $round): bool
    {
        return false;
    }

    public function resetLeaderboard(User $user): bool
    {
        return false;
    }

    public function hideFromLeaderboards(User $user): bool
    {
        return false;
    }
}
