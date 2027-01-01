<?php

namespace App\Data\Home;

use App\Data\Media\MediaImageData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Rendered view of the `switcher` section; an unusable image or link is null.
 */
#[TypeScript]
class HomeSwitcherItemData extends Data
{
    public function __construct(
        public string $label,
        public string $title,
        public string $text,
        public ?MediaImageData $image,
        public string $imageAlt,
        public ?HomeLinkData $action,
    ) {}
}
