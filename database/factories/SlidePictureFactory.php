<?php

namespace Database\Factories;

use App\Models\SlidePicture;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SlidePicture>
 */
class SlidePictureFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->words(2, true),
            'image' => 'slide-pictures/'.fake()->unique()->slug(2).'.jpg',
            'reference' => 'Genesis 1:1',
            'verse_en' => fake()->sentence(),
            'active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['active' => false]);
    }
}
