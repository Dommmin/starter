<?php

namespace Database\Factories;

use App\Enums\NewsletterStatus;
use App\Models\NewsletterSubscriber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NewsletterSubscriber>
 */
class NewsletterSubscriberFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'email' => fake()->unique()->safeEmail(),
            'locale' => 'en',
            'status' => NewsletterStatus::Pending,
            'source' => 'footer',
            'consented_at' => now(),
        ];
    }

    public function active(): static
    {
        return $this->state(fn (): array => ['status' => NewsletterStatus::Active, 'confirmed_at' => now()]);
    }
}
