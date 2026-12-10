<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shows the maintenance page to the public while the admin "Maintenance mode" setting is on.
 * The admin panel, its Livewire requests and the health check stay reachable, and so do signed-in admins.
 */
class CheckSiteMaintenance
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Setting::get('maintenance_enabled', false) || $request->is('admin', 'admin/*', 'livewire*', 'up')) {
            return $next($request);
        }

        $user = $request->user();

        if ($user instanceof User && $user->isAdmin()) {
            return $next($request);
        }

        $message = trim((string) Setting::get('maintenance_message', ''));

        if ($request->expectsJson()) {
            return response()->json(['message' => $message !== '' ? $message : 'Down for maintenance.'], 503);
        }

        return response()->view('errors.503', ['message' => $message], 503, ['Retry-After' => 300]);
    }
}
