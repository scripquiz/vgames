<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->must_change_password) {
            return $next($request);
        }

        if ($request->routeIs('profile', 'user-password.update', 'logout', 'filament.admin.auth.logout')) {
            return $next($request);
        }

        return redirect()->route('profile')
            ->with('password_notice', 'Please change your temporary password to continue.');
    }
}
