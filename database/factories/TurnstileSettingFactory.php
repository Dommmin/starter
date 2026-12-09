<?php

namespace Database\Factories;

use App\Models\TurnstileSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TurnstileSetting>
 */
class TurnstileSettingFactory extends Factory
{
    /**
     * Define the model's default state: the singleton row with Cloudflare's
     * published always-pass test keys.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id' => TurnstileSetting::SINGLETON_ID,
            'site_key' => '1x00000000000000000000AA',
            'secret_key' => '1x0000000000000000000000000000000AA',
            'updated_by' => null,
        ];
    }
}
