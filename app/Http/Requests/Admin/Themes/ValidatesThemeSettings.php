<?php

namespace App\Http\Requests\Admin\Themes;

use App\Enums\ThemeFont;
use App\Models\CustomTheme;
use App\Themes\CustomCssValidator;
use App\Themes\Stored\StoredTheme;
use App\Themes\Theme;
use App\Themes\ThemeCatalogue;
use Closure;
use Illuminate\Validation\Rule;

/**
 * Rules shared by saving a theme and trying a draft: the settings StoredTheme
 * accepts. An absent or empty setting means "as in the base theme". Overrides
 * and custom CSS need `themes.advanced`; absent ones stay as they are stored.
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
            ...$this->advancedRules(),
            'accept_contrast' => ['missing'],
        ];
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function advancedRules(): array
    {
        if (! $this->isAdvanced()) {
            // Refused rather than ignored, so nobody believes they were saved.
            return ['overrides' => ['missing'], 'custom_css' => ['missing']];
        }

        $mode = ['nullable', 'array:'.implode(',', StoredTheme::colorTokens())];
        $color = ['bail', 'required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
            $token = substr($attribute, (int) strrpos($attribute, '.') + 1);

            if (! StoredTheme::isOverride($token, (string) $value)) {
                $fail(__($token === '--overlay' ? 'admin.themes.advanced.invalidOverlay' : 'admin.themes.advanced.invalidColor'));
            }
        }];

        return [
            'overrides' => ['nullable', 'array:light,dark'],
            'overrides.light' => $mode,
            'overrides.dark' => $mode,
            'overrides.light.*' => $color,
            'overrides.dark.*' => $color,
            'custom_css' => ['nullable', 'bail', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                $error = app(CustomCssValidator::class)->error((string) $value);

                if ($error !== null) {
                    $fail(__($error));
                }
            }],
        ];
    }

    private function isAdvanced(): bool
    {
        return $this->user()?->can('advanced', CustomTheme::class) ?? false;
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

    /**
     * The advanced columns this request changes; one that was not sent is not
     * listed. No colour or no CSS at all is null.
     *
     * @return array{overrides?: array<string, array<string, string>>|null, custom_css?: string|null}
     */
    public function advanced(): array
    {
        $validated = $this->validated();
        $advanced = [];

        if (array_key_exists('overrides', $validated)) {
            $advanced['overrides'] = array_filter($validated['overrides'] ?? []) ?: null;
        }

        if (array_key_exists('custom_css', $validated)) {
            $advanced['custom_css'] = $validated['custom_css'];
        }

        return $advanced;
    }
}
