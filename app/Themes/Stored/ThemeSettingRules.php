<?php

namespace App\Themes\Stored;

use App\Enums\ThemeFont;
use App\Enums\VisualDirection;
use App\Themes\Theme;
use Illuminate\Validation\Rule;

/**
 * Validation rules of the settings StoredTheme accepts, by setting. One source
 * for the theme form and for the proposals of the assistant.
 */
class ThemeSettingRules
{
    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        $font = ['nullable', 'string', Rule::enum(ThemeFont::class)];

        return [
            ...array_fill_keys(StoredTheme::COLORS, ['nullable', 'bail', 'string', 'regex:'.StoredTheme::HEX]),
            'layout' => ['nullable', 'string', Rule::enum(VisualDirection::class)],
            'headingFont' => $font,
            'bodyFont' => $font,
            'radius' => ['nullable', 'string', Rule::in(array_keys(StoredTheme::RADII))],
            'effect' => ['nullable', 'string', Rule::in([StoredTheme::NO_EFFECT, ...Theme::EFFECTS])],
        ];
    }
}
