<?php

namespace App\Data\Admin;

use App\Data\Content\ContentLocalesData;
use App\Data\Listing\RecordOptionData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Props of the `admin/lead-magnets/create` and `edit` screens.
 */
#[TypeScript]
class LeadMagnetEditorData extends Data
{
    /**
     * @param  list<RecordOptionData>  $fileOptions  Files of the library that are not images.
     * @param  list<RecordOptionData>  $coverOptions  Usable images of the library.
     */
    public function __construct(
        public LeadMagnetData $magnet,
        public ContentLocalesData $locales,
        public array $fileOptions,
        public array $coverOptions,
        public bool $canDelete,
        public bool $canUpdate = true,
    ) {}
}
