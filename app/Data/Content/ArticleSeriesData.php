<?php

namespace App\Data\Content;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Series box of a public article: at least two visible parts.
 */
#[TypeScript]
class ArticleSeriesData extends Data
{
    /**
     * @param  list<ArticleSeriesPartData>  $parts
     */
    public function __construct(
        public string $name,
        public array $parts,
    ) {}
}
