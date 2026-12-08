<?php

namespace App\Data\Admin\ArticleSeries;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Props of the `admin/article-series/index` screen.
 */
#[TypeScript]
class ArticleSeriesIndexData extends Data
{
    /**
     * @param  list<ArticleSeriesListItemData>  $items
     */
    public function __construct(
        public array $items,
        public bool $canCreate,
    ) {}
}
