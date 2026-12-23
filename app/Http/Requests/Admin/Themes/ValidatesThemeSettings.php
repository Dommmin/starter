<?php

namespace App\Http\Requests\Admin\Themes;

use App\Enums\ThemeFont;
use App\Themes\Stored\StoredTheme;
use App\Themes\Theme;
use App\Themes\ThemeCatalogue;
use Illuminate\Validation\Rule;

/**
 * Rules shared by saving a theme and trying a draft: the settings StoredTheme
 * accepts. An absent or empty setting means "as in the base theme".
 */
trait ValidatesThemeSettings
{
    /**
     * @return array<string, list<mixed>>
     */
    private function themeRules(): array
    {
        $font = ['nullable', 'string', Rule::enum(ThemeFont::class)];

        return [
            'settings' => ['present', 'array:'.implode(',', StoredTheme::SETTINGS)],
            ...array_fill_keys(
                array_map(fn (string $color): string => "settings.{$color}", StoredTheme::COLORS),
                ['nullable', 'bail', 'string', 'regex:'.StoredTheme::HEX],
            ),
            'settings.headingFont' => $font,
            'settings.bodyFont' => $font,
            'settings.radius' => ['nullable', 'string', Rule::in(array_keys(StoredTheme::RADII))],
            'settings.effect' => ['nullable', 'string', Rule::in([StoredTheme::NO_EFFECT, ...Theme::EFFECTS])],
            // Refused rather than ignored, so nobody believes they were saved.
            'overrides' => ['missing'],
            'custom_css' => ['missing'],
            'accept_contrast' => ['missing'],
        ];
    }

    /**
     * @return list<mixed>
     */
    private function nameRules(): array
    {
        return ['string', 'max:80', 'not_regex:/\p{Cc}/u'];
    }

    /**
     * @return list<mixed>
     */
    private function sourceRules(): array
    {
        return ['string', Rule::in(array_keys(app(ThemeCatalogue::class)->all()))];
    }

    /**
     * The chosen settings, without the ones left as in the base theme.
     *
     * @return array<string, string>
     */
    public function settings(): array
    {
        /** @var array<string, string|null> $settings */
        $settings = $this->validated('settings');

        return array_filter($settings, fn (?string $value): bool => $value !== null);
    }
}
