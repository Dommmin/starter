<?php

namespace App\Data\Admin\Settings;

use App\Data\Content\ContentLocalesData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Props of the `admin/site-settings/edit` screen.
 */
#[TypeScript]
class SiteSettingsEditorData extends Data
{
    /**
     * @param  list<SocialNetworkOptionData>  $socialNetworks
     * @param  list<string>  $themes  Slugs.
     * @param  array<string, string>  $themeNames  Name by slug.
     * @param  array<string, string>  $themeDescriptions  Description by slug; themes made in the panel have none.
     * @param  array<string, string>  $themeEffects  Effect by slug, for themes that have one.
     * @param  string  $activeTheme  What visitors see now.
     * @param  string|null  $previewTheme  What this session previews.
     * @param  bool  $canUpdate  False makes the screen read-only.
     */
    public function __construct(
        public SiteSettingsFormData $settings,
        public ContentLocalesData $locales,
        public array $socialNetworks,
        public array $themes,
        public array $themeNames,
        public array $themeDescriptions,
        public array $themeEffects,
        public string $activeTheme,
        public ?string $previewTheme,
        public bool $canUpdate,
    ) {}
}
