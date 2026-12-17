<?php

namespace App\Data\Content;

use App\Data\Listing\ListPaginationData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Props of the public `public/projects/index` screen.
 */
#[TypeScript]
class PublicProjectListData extends Data
{
    /**
     * @param  list<PublicProjectSummaryData>  $items
     */
    public function __construct(
        public array $items,
        public ListPaginationData $pagination,
        public string $locale,
        public ?string $contactUrl,
    ) {}
}
