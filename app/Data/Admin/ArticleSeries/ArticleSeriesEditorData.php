<?php

namespace App\Data\Admin\ArticleSeries;

use App\Data\Content\ContentLocalesData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Props of the `admin/article-series/create` and `edit` screens.
 */
#[TypeScript]
class ArticleSeriesEditorData extends Data
{
    public function __construct(
        public ArticleSeriesFormData $series,
        public ContentLocalesData $locales,
        public bool $canDelete,
        public bool $canUpdate = true,
    ) {}
}
