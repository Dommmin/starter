<?php

namespace App\Data\Admin\ArticleCtas;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Props of the `admin/article-ctas/index` screen.
 */
#[TypeScript]
class ArticleCtaIndexData extends Data
{
    /**
     * @param  list<ArticleCtaListItemData>  $items
     */
    public function __construct(
        public array $items,
        public bool $canCreate,
    ) {}
}
