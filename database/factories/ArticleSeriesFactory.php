<?php

namespace Database\Factories;

use App\Models\ArticleSeries;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ArticleSeries>
 */
class ArticleSeriesFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = ucfirst(fake()->unique()->word().' '.fake()->word());

        return [
            'name' => ['en' => $title, 'pl' => $title.' PL'],
        ];
    }
}
