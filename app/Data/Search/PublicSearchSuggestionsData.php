<?php

namespace App\Data\Search;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * JSON answer of the as-you-type suggestions.
 */
#[TypeScript]
class PublicSearchSuggestionsData extends Data
{
    /**
     * @param  list<PublicSearchResultData>  $results
     */
    public function __construct(
        public string $query,
        public array $results,
    ) {}
}
