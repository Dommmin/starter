<?php

namespace App\Data\Admin\Pages;

use App\Data\Content\ContentLocalesData;
use App\Enums\ContentFormat;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Props of the `admin/pages/create` and `admin/pages/edit` screens.
 */
#[TypeScript]
class PageEditorData extends Data
{
    /**
     * @param  int  $trashDays  Days a deleted record stays in the trash.
     * @param  ContentFormat  $defaultContentFormat  Editor of content that has not been written yet.
     * @param  array<string, string>  $previewUrls  Locale => signed admin preview URL of each saved translation.
     */
    public function __construct(
        public PageFormData $page,
        public ContentLocalesData $locales,
        public PageAbilitiesData $can,
        public array $previewUrls = [],
        public int $trashDays = 30,
        public ContentFormat $defaultContentFormat = ContentFormat::Tiptap,
    ) {}
}
