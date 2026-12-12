<?php

namespace Database\Factories;

use App\Models\Message;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Message>
 */
class MessageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->words(3, true),
            'body' => fake()->paragraph(),
            'audience' => Message::ALL,
            'requires_acknowledgement' => false,
            'sent_at' => now(),
        ];
    }

    public function requiringAcknowledgement(): static
    {
        return $this->state(['requires_acknowledgement' => true]);
    }
}
