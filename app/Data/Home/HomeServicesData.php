<?php

namespace App\Data\Home;

use App\Data\Content\PublicServiceSummaryData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Rendered `services` section with the catalog services of the page language.
 */
#[TypeScript]
class HomeServicesData extends Data
{
    /**
     * @param  list<PublicServiceSummaryData>  $items
     */
    public function __construct(
        public array $items,
        public ?string $title,
        public ?string $description,
        public string $listUrl,
    ) {}
}
