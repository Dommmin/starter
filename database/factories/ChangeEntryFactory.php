<?php

namespace Database\Factories;

use App\Enums\ChangeOperation;
use App\Models\ChangeEntry;
use App\Models\ChangeSet;
use App\Models\Page;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChangeEntry>
 */
class ChangeEntryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'change_set_id' => ChangeSet::factory(),
            'position' => 0,
            'subject_type' => (new Page)->getMorphClass(),
            'subject_id' => Page::factory(),
            'operation' => ChangeOperation::Update,
            'before' => ['title' => 'Old title'],
            'after' => ['title' => 'New title'],
            'undone_at' => null,
            'pruned_at' => null,
        ];
    }
}
