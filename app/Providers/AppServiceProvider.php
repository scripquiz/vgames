<?php

namespace App\Providers;

use App\Enums\Role;
use App\Listeners\SkipInternalMailDomains;
use App\Models\User;
use App\Observers\UserObserver;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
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
        Event::listen(MessageSending::class, SkipInternalMailDomains::class);

        Event::listen(Login::class, function (Login $event) {
            if ($event->user instanceof User) {
                User::withoutTimestamps(fn () => $event->user->newQuery()
                    ->whereKey($event->user->getKey())
                    ->update(['last_login_at' => now()]));
            }
        });

        // Approving or un-approving a player re-ranks the rounds they played.
        User::observe(UserObserver::class);

        // Play API limits (PLAN.md §5): per signed-in user, else per IP.
        foreach (['play-start' => 'start_per_minute', 'play-submit' => 'submit_per_minute'] as $name => $key) {
            RateLimiter::for($name, fn (Request $request) => Limit::perMinute((int) config("vgames.play.{$key}", 20))
                ->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
        }

        // Beta feedback: a handful per hour per user, else per IP.
        RateLimiter::for('quiz-clash-answer', fn (Request $request) => Limit::perMinute(30)->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
        RateLimiter::for('quiz-clash-leave', fn (Request $request) => Limit::perMinute(30)->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
        RateLimiter::for('quiz-clash-join', fn (Request $request) => Limit::perMinute(20)->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
        RateLimiter::for('quiz-clash-state', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->getAuthIdentifier() ?? $request->ip()));

        RateLimiter::for('feedback', fn (Request $request) => Limit::perHour(5)
            ->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
    }
}
