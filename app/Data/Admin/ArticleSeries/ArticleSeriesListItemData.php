<?php

namespace App\Data\Admin\ArticleSeries;

use App\Models\ArticleSeries;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Row of the series list. Requires `articles_count`.
 */
#[TypeScript]
class ArticleSeriesListItemData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public int $articlesCount,
    ) {}

    public static function fromModel(ArticleSeries $series, string $locale, string $fallback): self
    {
        return new self(
            id: $series->id,
            name: $series->nameIn($locale, $fallback),
            articlesCount: (int) $series->getAttribute('articles_count'),
        );
    }
}
