<?php

namespace Database\Factories;

use App\Models\SmsSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SmsSetting>
 */
class SmsSettingFactory extends Factory
{
    /**
     * Define the model's default state: the singleton row with a synthetic
     * token.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id' => SmsSetting::SINGLETON_ID,
            'api_token' => 'synthetic-sms-token',
            'sender_name' => null,
            'updated_by' => null,
        ];
    }
}
