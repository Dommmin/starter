<?php

namespace Database\Factories;

use App\Models\CustomTheme;
use App\Themes\StudioTheme;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An untouched copy of the studio theme.
 *
 * @extends Factory<CustomTheme>
 */
class CustomThemeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'slug' => CustomTheme::newSlug(),
            'name' => $this->faker->words(2, true),
            'base_theme' => StudioTheme::SLUG,
            'settings' => [],
            'overrides' => null,
            'custom_css' => null,
        ];
    }

    public function basedOn(string $theme): static
    {
        return $this->state(['base_theme' => $theme]);
    }
}
