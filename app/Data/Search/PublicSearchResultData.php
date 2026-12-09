<?php

namespace App\Data\Search;

use App\Enums\SearchResultType;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One hit of the public search.
 */
#[TypeScript]
class PublicSearchResultData extends Data
{
    public function __construct(
        public SearchResultType $type,
        public string $title,
        public string $url,
        public ?string $excerpt,
    ) {}
}
