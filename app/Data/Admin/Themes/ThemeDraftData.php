<?php

namespace App\Data\Admin\Themes;

use App\Themes\Stored\ThemeDraft;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Unsaved changes this session tried on the site; the form starts from them
 * instead of the saved theme.
 */
#[TypeScript]
class ThemeDraftData extends Data
{
    /**
     * @param  string|null  $name  Null when the name was left empty.
     * @param  string|null  $version  Send it back on update in place of ThemeFormData::$version, so that a
     *                                change saved in the meantime ends in a conflict. Null for a new theme.
     * @param  ThemeAdvancedData|null  $advanced  With the changes of the draft; null without `themes.advanced`.
     */
    public function __construct(
        public ?string $name,
        public ThemeSettingsData $settings,
        public ?string $version,
        public ?ThemeAdvancedData $advanced,
    ) {}

    public static function fromDraft(ThemeDraft $draft, ?ThemeAdvancedData $advanced): self
    {
        return new self($draft->name, ThemeSettingsData::fromSettings($draft->settings), $draft->version, $advanced);
    }
}
