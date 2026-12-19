<?php

namespace Database\Factories;

use App\Models\LeadMagnet;
use App\Models\MediaAsset;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LeadMagnet>
 */
class LeadMagnetFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'slug' => fake()->unique()->slug(2),
            'content' => ['en' => [
                'title' => fake()->sentence(3),
                'description' => fake()->sentence(10),
                'cta_label' => 'Download',
            ]],
            'media_asset_id' => MediaAsset::factory()->pdf()->clean(),
            'cover_media_id' => null,
            'enabled' => true,
            'updated_by' => null,
        ];
    }

    public function disabled(): static
    {
        return $this->state(fn (): array => ['enabled' => false]);
    }

    public function withoutFile(): static
    {
        return $this->state(fn (): array => ['media_asset_id' => null]);
    }
}
