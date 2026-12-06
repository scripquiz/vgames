<?php

namespace Database\Factories;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'full_name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'mobile_e164' => '+919'.fake()->unique()->numerify('#########'),
            'country_code' => 'IN',
            'whatsapp_opt_in' => false,
            'privacy_accepted_at' => now(),
            'status' => UserStatus::Pending,
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function approved(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => UserStatus::Approved,
            'leaderboard_name' => 'player_'.Str::lower(Str::random(8)),
            'approved_at' => now(),
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn (array $attributes) => ['status' => UserStatus::Rejected]);
    }

    public function banned(): static
    {
        return $this->state(fn (array $attributes) => ['status' => UserStatus::Banned]);
    }

    public function whatsappOptedIn(): static
    {
        return $this->state(fn (array $attributes) => [
            'whatsapp_opt_in' => true,
            'whatsapp_opt_in_at' => now(),
        ]);
    }
}
