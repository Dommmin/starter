<?php

namespace App\Data\Home;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One view of the `switcher` section: the short label of its control and the
 * content shown when it is chosen.
 */
#[TypeScript]
class SwitcherItemData extends Data
{
    public function __construct(
        public string $label,
        public string $title,
        public string $text,
        public ?int $imageId = null,
        public ?HomeActionData $action = null,
    ) {}
}
