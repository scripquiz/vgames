<?php

namespace Database\Factories;

use App\Models\Feedback;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Feedback>
 */
class FeedbackFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => null,
            'email' => null,
            'category' => fake()->randomElement(array_keys(Feedback::CATEGORIES)),
            'message' => fake()->sentence(),
            'page_url' => fake()->url(),
            'user_agent' => 'Pest',
            'read_at' => null,
        ];
    }

    /** A guest's message from the Contact page. */
    public function contact(): static
    {
        return $this->state(fn (): array => [
            'category' => Feedback::CONTACT,
            'name' => fake()->name(),
            'email' => fake()->safeEmail(),
            'subject' => fake()->sentence(4),
            'page_url' => null,
        ]);
    }
}
