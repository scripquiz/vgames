<?php

namespace Database\Factories;

use App\Models\Announcement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Announcement>
 */
class AnnouncementFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->words(3, true),
            'message' => fake()->sentence(),
            'link_url' => null,
            'link_label' => null,
            'audience' => Announcement::EVERYONE,
            'style' => 'info',
            'layout' => Announcement::STRIP,
            'image' => null,
            'mobile_image' => null,
            'center_text' => false,
            'dismissible' => true,
            'is_active' => true,
            'starts_at' => null,
            'ends_at' => null,
        ];
    }

    public function approvedUsersOnly(): static
    {
        return $this->state(['audience' => Announcement::APPROVED_USERS]);
    }

    public function fixed(): static
    {
        return $this->state(['dismissible' => false]);
    }

    public function hero(): static
    {
        return $this->state(['layout' => Announcement::HERO]);
    }

    public function off(): static
    {
        return $this->state(['is_active' => false]);
    }

    public function scheduled(): static
    {
        return $this->state(['starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2)]);
    }

    public function expired(): static
    {
        return $this->state(['starts_at' => now()->subDays(2), 'ends_at' => now()->subDay()]);
    }
}
