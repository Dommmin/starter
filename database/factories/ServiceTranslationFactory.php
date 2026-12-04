<?php

namespace Database\Factories;

use App\Models\Service;
use App\Models\ServiceTranslation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceTranslation>
 */
class ServiceTranslationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'service_id' => Service::factory(),
            'locale' => 'pl',
            'name' => fake()->words(3, true),
            'description' => fake()->paragraph(),
            'slug' => fake()->unique()->slug(3),
        ];
    }
}
