<?php

namespace App\Data\Admin\Themes;

use App\Enums\VisualDirection;
use App\Themes\ThemeStylesheet;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A page layout to choose, and which of the other settings it fills in when
 * they are left as they are.
 */
#[TypeScript]
class ThemeLayoutOptionData extends Data
{
    public function __construct(
        public VisualDirection $value,
        public bool $setsHeadingFont,
        public bool $setsBodyFont,
        public bool $setsRadius,
    ) {}

    public static function fromLayout(VisualDirection $layout): self
    {
        $tokens = (new ThemeStylesheet)->compositionTokens($layout);

        return new self(
            value: $layout,
            setsHeadingFont: isset($tokens['--font-heading']),
            setsBodyFont: isset($tokens['--font-sans']),
            setsRadius: isset($tokens['--radius']),
        );
    }
}
