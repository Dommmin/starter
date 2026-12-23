<?php

namespace App\Data\Admin\Themes;

use App\Models\CustomTheme;
use App\Support\Audit\AuditChanges;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The stored theme on the edit screen. `version` must be sent back on update
 * for optimistic locking. Saving an active theme publishes it.
 *
 * `hasReservedSettings` is all that an account without `themes.advanced`
 * is told about overrides and custom CSS; `advanced` is null for it. The
 * colours of the overrides can still be seen in the stylesheet of the sample,
 * as on the site; only the custom CSS is hidden completely.
 */
#[TypeScript]
class ThemeFormData extends Data
{
    public function __construct(
        public int $id,
        public string $slug,
        public string $name,
        public ThemeSettingsData $settings,
        public string $version,
        public bool $isActive,
        public bool $hasReservedSettings,
        public ?ThemeAdvancedData $advanced,
    ) {}

    /**
     * @param  bool  $isAdvanced  Whether the reader holds `themes.advanced`.
     */
    public static function fromTheme(CustomTheme $theme, bool $isActive, bool $isAdvanced): self
    {
        return new self(
            id: $theme->id,
            slug: $theme->slug,
            name: $theme->name,
            settings: ThemeSettingsData::fromSettings($theme->settings),
            version: self::versionOf($theme),
            isActive: $isActive,
            hasReservedSettings: ! $isAdvanced && $theme->hasAdvancedSettings(),
            advanced: $isAdvanced ? ThemeAdvancedData::fromRecord($theme) : null,
        );
    }

    /**
     * A fingerprint of everything that decides the look, also what this form
     * does not show. Keyed, so that a reader of the page cannot test guesses
     * about the hidden part. A timestamp would miss two saves in one second.
     */
    public static function versionOf(CustomTheme $theme): string
    {
        return hash_hmac('sha256', json_encode([
            $theme->name,
            AuditChanges::canonical($theme->settings),
            AuditChanges::canonical($theme->overrides),
            $theme->custom_css,
        ], JSON_THROW_ON_ERROR), (string) config('app.key'));
    }
}
