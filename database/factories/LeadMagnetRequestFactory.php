<?php

namespace Database\Factories;

use App\Models\LeadMagnet;
use App\Models\LeadMagnetRequest;
use App\Models\NewsletterSubscriber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LeadMagnetRequest>
 */
class LeadMagnetRequestFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'lead_magnet_id' => LeadMagnet::factory(),
            'newsletter_subscriber_id' => NewsletterSubscriber::factory(),
            'source' => 'article',
            'requested_at' => now(),
        ];
    }
}
