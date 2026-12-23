<?php

namespace App\Data\Admin\Themes;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Props of the `admin/themes/create` and `admin/themes/edit` screens.
 */
#[TypeScript]
class ThemeEditorData extends Data
{
    /**
     * @param  ThemeFormData|null  $theme  Null on the create screen.
     * @param  ThemeSourceData|null  $source  Null on the edit screen.
     * @param  ThemeDraftData|null  $draft  Null without unsaved changes of this theme, or of a copy of this source.
     * @param  ThemeBaseData|null  $base  Null when the base is gone: the theme can only be deleted.
     * @param  string  $previewSlug  `data-theme` of the live preview.
     * @param  ThemeAdvancedOptionsData|null  $advanced  Null without `themes.advanced`, and when the base is gone.
     */
    public function __construct(
        public ?ThemeFormData $theme,
        public ?ThemeSourceData $source,
        public ?ThemeDraftData $draft,
        public ?ThemeBaseData $base,
        public ThemeOptionsData $options,
        public string $previewSlug,
        public ThemeAbilitiesData $can,
        public ?ThemeAdvancedOptionsData $advanced,
    ) {}
}
