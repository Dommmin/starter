<?php

namespace Database\Factories;

use App\Models\PushSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PushSetting>
 */
class PushSettingFactory extends Factory
{
    /**
     * Synthetic keys: tests never reach a push service.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id' => PushSetting::SINGLETON_ID,
            'public_key' => 'test-public-key',
            'private_key' => 'test-private-key',
            'contact_email' => 'owner@example.com',
        ];
    }
}
