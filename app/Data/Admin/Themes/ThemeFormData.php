<?php

namespace App\Data\Admin\Themes;

use App\Models\CustomTheme;
use App\Support\Audit\AuditChanges;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The stored theme on the edit screen. `version` must be sent back on update
 * for optimistic locking. Saving an active theme publishes it.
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
    ) {}

    public static function fromTheme(CustomTheme $theme, bool $isActive): self
    {
        return new self(
            id: $theme->id,
            slug: $theme->slug,
            name: $theme->name,
            settings: ThemeSettingsData::fromSettings($theme->settings),
            version: self::versionOf($theme),
            isActive: $isActive,
        );
    }

    /**
     * A fingerprint of everything that decides the look, also what this form
     * does not show. A timestamp would miss two saves within one second.
     */
    public static function versionOf(CustomTheme $theme): string
    {
        return hash('sha256', json_encode([
            $theme->name,
            AuditChanges::canonical($theme->settings),
            AuditChanges::canonical($theme->overrides),
            $theme->custom_css,
        ], JSON_THROW_ON_ERROR));
    }
}
