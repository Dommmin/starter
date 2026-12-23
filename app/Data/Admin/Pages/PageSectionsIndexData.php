<?php

namespace App\Data\Admin\Pages;

use App\Data\Admin\HomeSections\HomeSectionListItemData;
use App\Data\Content\ContentLocalesData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class PageSectionsIndexData extends Data
{
    /**
     * @param  list<HomeSectionListItemData>  $items
     * @param  list<string>  $availableTypes
     * @param  list<ContentBlockData>  $blocks  Shared blocks of the language.
     * @param  list<int>  $sharedSectionIds  Listed sections that follow a block.
     * @param  bool  $publishLocked  Read-only only because the language is published and the account may not publish.
     * @param  list<int>  $lockedSectionIds  Sections of an editable list whose shared content is live on another page, so the account may not change it.
     */
    public function __construct(
        public int $pageId,
        public ?string $pageTitle,
        public string $locale,
        public ContentLocalesData $locales,
        public array $items,
        public array $availableTypes,
        public bool $canUpdate,
        public array $blocks = [],
        public array $sharedSectionIds = [],
        public bool $publishLocked = false,
        public array $lockedSectionIds = [],
    ) {}
}
