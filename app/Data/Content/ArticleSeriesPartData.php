<?php

namespace App\Data\Content;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One visible part of an article series.
 */
#[TypeScript]
class ArticleSeriesPartData extends Data
{
    public function __construct(
        public int $part,
        public string $title,
        public string $url,
        public bool $isCurrent,
    ) {}
}
