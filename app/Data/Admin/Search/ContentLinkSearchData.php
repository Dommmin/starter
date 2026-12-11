<?php

namespace App\Data\Admin\Search;

use App\Data\Search\PublicSearchResultData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * JSON response of `admin.content-links`: published content the editor can
 * link to, with site paths as URLs.
 */
#[TypeScript]
class ContentLinkSearchData extends Data
{
    /**
     * @param  list<PublicSearchResultData>  $results
     */
    public function __construct(
        public array $results,
    ) {}
}
