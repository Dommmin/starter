<?php

namespace App\Data\Content;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Call to action under a public article, in the reader's language. The
 * address is a relative path or an http(s) URL.
 */
#[TypeScript]
class ArticleCtaData extends Data
{
    /**
     * @param  string  $buttonLabel  Empty when the box offers a material.
     * @param  string  $url  Empty when the box offers a material.
     */
    public function __construct(
        public string $title,
        public string $text,
        public string $buttonLabel,
        public string $url,
        public ?LeadMagnetOfferData $magnet = null,
    ) {}
}
