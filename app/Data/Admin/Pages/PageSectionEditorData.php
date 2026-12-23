<?php

namespace App\Data\Admin\Pages;

use App\Data\Admin\HomeSections\HomeSectionEditorData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class PageSectionEditorData extends Data
{
    /**
     * @param  int|null  $sharedUses  Sections that follow the same block, or null for a section of its own.
     * @param  bool  $publishLocked  Read-only only because the language of the page is published and the account may not publish.
     * @param  bool  $blockPublishLocked  Read-only only because the shared block is live on another page.
     */
    public function __construct(
        public int $pageId,
        public ?string $pageTitle,
        public HomeSectionEditorData $editor,
        public ?int $sharedUses = null,
        public bool $publishLocked = false,
        public bool $blockPublishLocked = false,
    ) {}
}
