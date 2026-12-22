<?php

namespace Database\Factories;

use App\Enums\ChangeSetSource;
use App\Enums\ChangeSetStatus;
use App\Models\ChangeSet;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChangeSet>
 */
class ChangeSetFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'conversation_id' => null,
            'source' => ChangeSetSource::Assistant,
            'status' => ChangeSetStatus::Open,
            'summary' => null,
            'reverts_change_set_id' => null,
            'undone_at' => null,
            'undone_by' => null,
        ];
    }
}
