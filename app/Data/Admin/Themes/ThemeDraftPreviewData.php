<?php

namespace App\Data\Admin\Themes;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Answer of the live preview. `css` styles elements with
 * `data-appearance-preview`, `data-theme` (ThemeEditorData::$previewSlug) and
 * `data-mode`. Saving is refused while `failures` is not empty.
 */
#[TypeScript]
class ThemeDraftPreviewData extends Data
{
    /**
     * @param  list<ContrastFailureData>  $failures
     */
    public function __construct(
        public string $css,
        public array $failures,
    ) {}
}
