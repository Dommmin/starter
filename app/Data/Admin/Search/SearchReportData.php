<?php

namespace App\Data\Admin\Search;

use App\Enums\SearchReportError;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Deferred `report` prop of the statistics screen. With `error` set the
 * numbers are empty.
 */
#[TypeScript]
class SearchReportData extends Data
{
    /**
     * @param  list<SearchRowData>  $queries
     * @param  list<SearchRowData>  $pages
     */
    public function __construct(
        public ?SearchReportError $error,
        public ?string $from,
        public ?string $to,
        public int $clicks,
        public int $impressions,
        public float $ctr,
        public float $position,
        #[DataCollectionOf(SearchRowData::class)]
        public array $queries,
        #[DataCollectionOf(SearchRowData::class)]
        public array $pages,
    ) {}

    public static function failed(SearchReportError $error): self
    {
        return new self($error, null, null, 0, 0, 0.0, 0.0, [], []);
    }
}
