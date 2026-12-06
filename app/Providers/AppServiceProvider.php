<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Super admins can do everything; everyone else goes through policies/permissions.
        // Deleting a user still runs UserPolicy so nobody (super admins included) can
        // delete their own account or another super admin from the panel.
        Gate::before(function ($user, string $ability, array $arguments = []) {
            // Rules that bind even super admins live in UserPolicy: no creating
            // users from the panel, no deleting yourself or another super admin.
            $target = $arguments[0] ?? null;
            $isUserTarget = $target instanceof User || $target === User::class;

            if ($isUserTarget && in_array($ability, ['create', 'delete', 'forceDelete'], true)) {
                return null;
            }

            return $user instanceof User && $user->hasRole(Role::SuperAdmin->value) ? true : null;
        });

        // Record logins from both the player site and the admin panel without
        // writing an activity-log entry or touching updated_at.
        Event::listen(Login::class, function (Login $event) {
            if ($event->user instanceof User) {
                User::withoutTimestamps(fn () => $event->user->newQuery()
                    ->whereKey($event->user->getKey())
                    ->update(['last_login_at' => now()]));
            }
        });
    }
}
