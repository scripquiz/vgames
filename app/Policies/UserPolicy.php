<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;

/**
 * Admin-panel access to player accounts. Super admins pass everything except
 * delete/forceDelete via Gate::before (see AppServiceProvider).
 * Players never reach these checks because only admins can enter the panel.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, User $model): bool
    {
        return $user->isAdmin();
    }

    /** Players register themselves; there is no "create user" screen. */
    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, User $model): bool
    {
        if ($model->isSuperAdmin() && ! $user->isSuperAdmin()) {
            return false;
        }

        return $user->can(Permission::UsersManage->value);
    }

    public function delete(User $user, User $model): bool
    {
        return $this->canRemove($user, $model);
    }

    public function deleteAny(User $user): bool
    {
        return $user->can(Permission::UsersManage->value);
    }

    public function restore(User $user, User $model): bool
    {
        return $user->can(Permission::UsersManage->value);
    }

    public function restoreAny(User $user): bool
    {
        return $user->can(Permission::UsersManage->value);
    }

    public function forceDelete(User $user, User $model): bool
    {
        return $user->isSuperAdmin() && $this->canRemove($user, $model);
    }

    public function forceDeleteAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    private function canRemove(User $user, User $model): bool
    {
        if ($user->is($model) || $model->isSuperAdmin()) {
            return false;
        }

        return $user->isSuperAdmin() || $user->can(Permission::UsersManage->value);
    }
}
