<?php

namespace App\Data\Admin\Content;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Props of the services and projects order screens.
 */
#[TypeScript]
class CatalogOrderData extends Data
{
    /**
     * @param  list<CatalogOrderItemData>  $items  Every record in the public order.
     */
    public function __construct(
        public array $items,
        public bool $canReorder,
    ) {}
}
