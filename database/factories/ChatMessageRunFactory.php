<?php

namespace Database\Factories;

use App\Enums\ChatRunStatus;
use App\Models\ChatMessageRun;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ChatMessageRun>
 */
class ChatMessageRunFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'conversation_id' => (string) Str::uuid(),
            'user_id' => User::factory(),
            'change_set_id' => null,
            'status' => ChatRunStatus::Queued,
            'error' => null,
        ];
    }

    /**
     * Indicate that the message ended with an error code.
     */
    public function failed(string $error): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => ChatRunStatus::Failed,
            'error' => $error,
        ]);
    }
}
