<?php

namespace App\Actions\Search;

use App\Data\Search\PublicSearchResultData;
use App\Enums\SearchResultType;
use App\Models\PageTranslation;
use Illuminate\Database\Eloquent\Builder;

/**
 * Pages a visitor sees now in one language.
 */
class PageSearchType extends AbstractPublicSearchType
{
    public function type(): SearchResultType
    {
        return SearchResultType::Page;
    }

    /**
     * @return list<PublicSearchResultData>
     */
    public function search(string $term, string $locale, int $limit): array
    {
        $pages = PageTranslation::search($term)
            ->query(fn (Builder $query) => $this->publishedPages($query, $locale))
            ->take($limit)
            ->get();

        $results = [];
        foreach ($pages as $page) {
            $results[] = $this->result($page->title, 'pages.show', $page->slug, $locale, $page->meta_description);
        }

        return $results;
    }

    /**
     * @param  Builder<PageTranslation>  $query
     * @return Builder<PageTranslation>
     */
    private function publishedPages(Builder $query, string $locale): Builder
    {
        return $query->published()->where('locale', $locale);
    }
}
