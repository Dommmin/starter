<?php

namespace App\Data\Admin\Themes;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Two colours of a theme that are too close: `front` (text, field border or
 * focus ring) on `back`, as token names such as `--foreground`.
 */
#[TypeScript]
class ContrastFailureData extends Data
{
    /**
     * @param  'light'|'dark'  $mode
     * @param  float  $minimum  4.5 for text, 3 for field borders and the focus ring.
     */
    public function __construct(
        #[LiteralTypeScriptType("'light' | 'dark'")]
        public string $mode,
        public string $front,
        public string $back,
        public float $ratio,
        public float $minimum,
    ) {}
}
