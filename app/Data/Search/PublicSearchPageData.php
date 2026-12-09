<?php

namespace App\Data\Search;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Props of the public `public/search` screen.
 */
#[TypeScript]
class PublicSearchPageData extends Data
{
    /**
     * @param  list<PublicSearchResultData>  $results
     */
    public function __construct(
        public string $query,
        public array $results,
        public bool $tooShort,
        public string $locale,
    ) {}
}
