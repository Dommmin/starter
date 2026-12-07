<?php

namespace Database\Factories;

use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->words(3, true),
            'problem' => fake()->paragraph(),
            'solution' => fake()->paragraph(),
            'outcome' => fake()->paragraph(),
            'cover_media_id' => null,
            'slug' => fake()->unique()->slug(3),
            'published' => fake()->boolean(),
        ];
    }
}
