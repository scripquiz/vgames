<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Thin client for the Reoon Email Verifier API (single-email check and account balance).
 * The API key is sent in the query string, so it must only ever be used server-side and
 * is never put in an exception message.
 */
class ReoonEmailVerifier
{
    public const MODE_QUICK = 'quick';

    public const MODE_POWER = 'power';

    public function isConfigured(): bool
    {
        return filled(config('services.reoon.key'));
    }

    /**
     * Verify one email address.
     *
     * @return array<string, mixed>
     *
     * @throws RuntimeException
     */
    public function verify(string $email, string $mode = self::MODE_QUICK): array
    {
        $mode = $mode === self::MODE_POWER ? self::MODE_POWER : self::MODE_QUICK;

        return $this->get('verify', [
            'email' => $email,
            'mode' => $mode,
        ], $mode === self::MODE_POWER ? 90 : 20);
    }

    /**
     * Remaining credits for the configured key.
     *
     * @return array<string, mixed>
     *
     * @throws RuntimeException
     */
    public function balance(): array
    {
        return $this->get('check-account-balance/', [], 20);
    }

    /**
     * @param  array<string, string>  $query
     * @return array<string, mixed>
     */
    private function get(string $path, array $query, int $timeout): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('REOON_API_KEY is not set in the .env file.');
        }

        try {
            $response = $this->client($timeout)->get($path, $query + ['key' => config('services.reoon.key')]);
        } catch (ConnectionException) {
            throw new RuntimeException('Could not reach Reoon (network error or timeout). Try again.');
        }

        $data = $response->json();

        if (! $response->successful() || ! is_array($data)) {
            throw new RuntimeException('Reoon returned an unexpected response (HTTP '.$response->status().').');
        }

        if (($data['status'] ?? null) === 'error') {
            throw new RuntimeException('Reoon error: '.($data['reason'] ?? 'unknown reason'));
        }

        return $data;
    }

    private function client(int $timeout): PendingRequest
    {
        return Http::baseUrl('https://emailverifier.reoon.com/api/v1')
            ->acceptJson()
            ->timeout($timeout);
    }
}
