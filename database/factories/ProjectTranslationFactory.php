<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\ProjectTranslation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProjectTranslation>
 */
class ProjectTranslationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'locale' => 'pl',
            'name' => fake()->words(3, true),
            'problem' => fake()->paragraph(),
            'solution' => fake()->paragraph(),
            'outcome' => fake()->paragraph(),
            'slug' => fake()->unique()->slug(3),
        ];
    }
}
