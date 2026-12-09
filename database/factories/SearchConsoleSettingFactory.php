<?php

namespace Database\Factories;

use App\Models\SearchConsoleSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SearchConsoleSetting>
 */
class SearchConsoleSettingFactory extends Factory
{
    /**
     * Define the model's default state: the singleton row with a synthetic
     * key that cannot sign anything; tests that call Google set a real one.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id' => SearchConsoleSetting::SINGLETON_ID,
            'site_url' => 'sc-domain:example.com',
            'client_email' => 'reports@example-project.iam.gserviceaccount.com',
            'private_key' => 'synthetic-private-key',
            'updated_by' => null,
        ];
    }
}
