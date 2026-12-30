<?php

namespace Database\Factories;

use App\Enums\QuizClashLobbyMessageType;
use App\Models\QuizClashLobbyMessage;
use App\Models\QuizClashSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Makes default messages (no game) unless forSession() is used.
 *
 * @extends Factory<QuizClashLobbyMessage>
 */
class QuizClashLobbyMessageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'quiz_clash_session_id' => null,
            'type' => fake()->randomElement(QuizClashLobbyMessageType::cases()),
            'body' => fake()->sentence(),
            'reference' => null,
            'position' => 0,
            'is_active' => true,
        ];
    }

    public function forSession(QuizClashSession $session): static
    {
        return $this->state(fn (): array => ['quiz_clash_session_id' => $session->id]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
