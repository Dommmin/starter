<?php

namespace Database\Factories;

use App\Enums\NewsletterDelivery;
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

    /**
     * Amazon SES over SMTP, with credentials that only exist in tests.
     */
    public function ses(): static
    {
        return $this->state(fn (): array => [
            'delivery' => NewsletterDelivery::Ses,
            'ses_region' => 'eu-central-1',
            'ses_smtp_username' => 'AKIATESTUSER',
            'ses_smtp_password' => 'test-smtp-password',
            'ses_rate_per_second' => 10,
        ]);
    }
}
