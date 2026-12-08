<?php

namespace App\Data\Admin\ArticleCtas;

use App\Data\Content\ContentLocalesData;
use App\Data\Listing\RecordOptionData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Props of the `admin/article-ctas/create` and `edit` screens.
 */
#[TypeScript]
class ArticleCtaEditorData extends Data
{
    /**
     * @param  list<RecordOptionData>  $tagOptions  Every tag, named in the panel locale.
     */
    public function __construct(
        public ArticleCtaFormData $cta,
        public ContentLocalesData $locales,
        public array $tagOptions,
        public bool $canDelete,
        public bool $canUpdate = true,
    ) {}
}
