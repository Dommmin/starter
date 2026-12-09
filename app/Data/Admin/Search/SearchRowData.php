<?php

namespace App\Data\Admin\Search;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One query or page address of the report; `ctr` is a fraction from 0 to 1.
 */
#[TypeScript]
class SearchRowData extends Data
{
    public function __construct(
        public string $key,
        public int $clicks,
        public int $impressions,
        public float $ctr,
        public float $position,
    ) {}
}
