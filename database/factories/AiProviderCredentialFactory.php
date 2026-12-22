<?php

namespace Database\Factories;

use App\Enums\AiProvider;
use App\Models\AiProviderCredential;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiProviderCredential>
 */
class AiProviderCredentialFactory extends Factory
{
    /**
     * Define the model's default state with a synthetic OpenAI key.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'provider' => AiProvider::OpenAi,
            'api_key' => 'synthetic-panel-key',
            'model' => null,
            'url' => null,
            'region' => null,
            'updated_by' => null,
        ];
    }
}
