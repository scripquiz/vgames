<?php

namespace App\Http\Middleware;

use App\Rules\Turnstile;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

/**
 * Checks the Cloudflare Turnstile token on the public auth form POSTs
 * (login, register, forgot password). When Turnstile is not configured it is skipped outside production,
 * but in production the request is refused (fails closed) and an error is logged.
 */
class VerifyTurnstile
{
    /** Route names whose POST requests are protected. */
    public const ROUTES = ['login.store', 'register.store', 'password.email'];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('POST') && ! Turnstile::enabled() && app()->isProduction() && $this->isProtected($request)) {
            Log::critical('Turnstile secret key is not configured in production; refusing protected form POST.');

            abort(503, 'Security check unavailable. Please try again later.');
        }

        if ($request->isMethod('POST') && Turnstile::enabled() && $this->isProtected($request)) {
            Validator::make($request->only('cf-turnstile-response'), [
                'cf-turnstile-response' => Turnstile::rules(),
            ])->validate();
        }

        return $next($request);
    }

    private function isProtected(Request $request): bool
    {
        // Fortify's POST routes share URIs with the GET routes; match on path for robustness.
        $path = trim($request->path(), '/');

        return in_array($path, ['login', 'register', 'forgot-password'], true)
            || ($request->route() && in_array($request->route()->getName(), self::ROUTES, true));
    }
}
