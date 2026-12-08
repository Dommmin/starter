<?php

namespace Database\Factories;

use App\Models\NewsletterSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NewsletterSetting>
 */
class NewsletterSettingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['id' => NewsletterSetting::SINGLETON_ID];
    }
}
