<?php

namespace Database\Factories;

use App\Models\ArticleCta;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ArticleCta>
 */
class ArticleCtaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'content' => ['en' => [
                'title' => fake()->sentence(3),
                'text' => fake()->sentence(10),
                'button_label' => 'Contact us',
                'url' => '/contact',
            ]],
        ];
    }

    public function default(): static
    {
        return $this->state(fn (array $attributes) => ['is_default' => true]);
    }
}
