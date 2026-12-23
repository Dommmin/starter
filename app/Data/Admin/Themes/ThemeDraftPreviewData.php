<?php

namespace App\Data\Admin\Themes;

use Spatie\LaravelData\Data;
use Spatie\LaravelData\Optional;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\Optional as TypeScriptOptional;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Answer of the live preview. `css` styles elements with
 * `data-appearance-preview`, `data-theme` (ThemeEditorData::$previewSlug) and
 * `data-mode`. Saving a changed look is refused while `failures` is not empty,
 * unless an account with `themes.advanced` accepts it.
 */
#[TypeScript]
class ThemeDraftPreviewData extends Data
{
    /**
     * @param  list<ContrastFailureData>  $failures
     * @param  array{light: array<string, string>, dark: array<string, string>}|Optional  $colors  As in ThemeAdvancedOptionsData, only with `themes.advanced`.
     */
    public function __construct(
        public string $css,
        public array $failures,
        #[TypeScriptOptional]
        #[LiteralTypeScriptType('{ light: Record<string, string>; dark: Record<string, string> }')]
        public array|Optional $colors = new Optional,
    ) {}
}
