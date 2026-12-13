<?php

namespace Database\Factories;

use App\Models\SentEmail;
use App\Models\SentEmailRecipient;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SentEmailRecipient>
 */
class SentEmailRecipientFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'sent_email_id' => SentEmail::factory(),
            'user_id' => User::factory(),
        ];
    }

    public function sent(): static
    {
        return $this->state(['sent_at' => now()]);
    }

    public function failed(string $error = 'Mailbox unavailable'): static
    {
        return $this->state(['failed_at' => now(), 'error' => $error]);
    }
}
