<?php

namespace App\Data\Content;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Link to another visible article in the reader's language.
 */
#[TypeScript]
class ArticleLinkData extends Data
{
    public function __construct(
        public string $title,
        public string $url,
        public ?string $publishedAt,
    ) {}
}
