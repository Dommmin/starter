<?php

namespace App\Data\Admin\Services;

use App\Data\Listing\ListPaginationData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Props of the `admin/services/index` screen: the uniform list payload
 * `{ items, pagination, filters }` plus abilities.
 */
#[TypeScript]
class ServiceIndexData extends Data
{
    /**
     * @param  list<ServiceListItemData>  $items
     */
    public function __construct(
        public array $items,
        public ListPaginationData $pagination,
        public ServiceListFiltersData $filters,
        public ServiceAbilitiesData $can,
    ) {}
}
