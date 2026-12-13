<?php

namespace Database\Factories;

use App\Models\SentEmail;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SentEmail>
 */
class SentEmailFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'subject' => fake()->sentence(4),
            'body' => fake()->paragraph(),
            'audience' => 'individual',
            'audience_label' => 'Individual user',
            'recipient_count' => 0,
        ];
    }
}
