<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Validates a Cloudflare Turnstile token (field `cf-turnstile-response`).
 * Skipped when no secret key is configured, so local dev and tests work without keys.
 */
class Turnstile implements ValidationRule
{
    public static function enabled(): bool
    {
        return filled(config('vgames.turnstile.secret_key'));
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::enabled()) {
            return;
        }

        if (! is_string($value) || $value === '') {
            $fail('Please complete the security check.');

            return;
        }

        try {
            $response = Http::asForm()->timeout(5)->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                'secret' => config('vgames.turnstile.secret_key'),
                'response' => $value,
                'remoteip' => request()->ip(),
            ]);

            if (! $response->json('success')) {
                $fail('The security check failed. Please try again.');
            }
        } catch (Throwable $e) {
            report($e);
            $fail('The security check could not be verified. Please try again.');
        }
    }

    /** @return array<int, mixed> */
    public static function rules(): array
    {
        return self::enabled() ? ['required', new self] : ['nullable'];
    }
}
