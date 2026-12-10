<?php

namespace App\Data\Admin\Articles;

use App\Data\Content\ContentLocalesData;
use App\Data\Listing\RecordOptionData;
use App\Enums\ContentFormat;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Props of the `admin/articles/create` and `admin/articles/edit` screens.
 */
#[TypeScript]
class ArticleEditorData extends Data
{
    /**
     * @param  int  $trashDays  Days a deleted record stays in the trash.
     * @param  ContentFormat  $defaultContentFormat  Editor of content that has not been written yet.
     * @param  array<string, string>  $previewUrls  Locale => signed admin preview URL of each saved translation.
     * @param  list<RecordOptionData>  $tagOptions  Every tag, named in the panel locale.
     * @param  list<RecordOptionData>  $seriesOptions  Every series, named in the panel locale.
     */
    public function __construct(
        public ArticleFormData $article,
        public ContentLocalesData $locales,
        public ArticleAbilitiesData $can,
        public array $previewUrls = [],
        public array $tagOptions = [],
        public int $maxTags = 0,
        public int $trashDays = 30,
        public array $seriesOptions = [],
        public ContentFormat $defaultContentFormat = ContentFormat::Tiptap,
    ) {}
}
