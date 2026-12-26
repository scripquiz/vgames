<?php

namespace App\Policies;

use App\Models\SlidePicture;
use App\Models\User;

/**
 * Only super admins manage Slide Puzzle pictures; they pass via Gate::before.
 * Open this up to other admins when more of them join.
 */
class SlidePicturePolicy
{
    public function viewAny(User $user): bool
    {
        return false;
    }

    public function view(User $user, SlidePicture $slidePicture): bool
    {
        return false;
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, SlidePicture $slidePicture): bool
    {
        return false;
    }

    public function delete(User $user, SlidePicture $slidePicture): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
