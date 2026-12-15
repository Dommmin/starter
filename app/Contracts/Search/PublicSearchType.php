<?php

namespace App\Contracts\Search;

use App\Data\Search\PublicSearchResultData;
use App\Enums\SearchResultType;

/**
 * One kind of content the public search can find. Register the class in
 * App\Providers\PublicSearchServiceProvider; only what a visitor may see in
 * the searched language may be returned (never drafts or private data).
 */
interface PublicSearchType
{
    /**
     * Kind of content the hits of this source lead to.
     */
    public function type(): SearchResultType;

    /**
     * Up to `$limit` hits in one public language.
     *
     * @return list<PublicSearchResultData>
     */
    public function search(string $term, string $locale, int $limit): array;
}
