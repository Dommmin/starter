<?php

namespace App\Data\Admin\Projects;

use App\Data\Listing\ListPaginationData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Props of the `admin/projects/index` screen: the uniform list payload
 * `{ items, pagination, filters }` plus abilities.
 */
#[TypeScript]
class ProjectIndexData extends Data
{
    /**
     * @param  list<ProjectListItemData>  $items
     */
    public function __construct(
        public array $items,
        public ListPaginationData $pagination,
        public ProjectListFiltersData $filters,
        public ProjectAbilitiesData $can,
    ) {}
}
