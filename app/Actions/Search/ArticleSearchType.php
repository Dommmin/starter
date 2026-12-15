<?php

namespace App\Actions\Search;

use App\Data\Search\PublicSearchResultData;
use App\Enums\SearchResultType;
use App\Models\ArticleTranslation;
use Illuminate\Database\Eloquent\Builder;

/**
 * Articles a visitor sees now in one language (published, not scheduled for
 * later).
 */
class ArticleSearchType extends AbstractPublicSearchType
{
    public function type(): SearchResultType
    {
        return SearchResultType::Article;
    }

    /**
     * @return list<PublicSearchResultData>
     */
    public function search(string $term, string $locale, int $limit): array
    {
        $articles = ArticleTranslation::search($term)
            ->query(fn (Builder $query) => $this->publishedArticles($query, $locale))
            ->take($limit)
            ->get();

        $results = [];
        foreach ($articles as $article) {
            $results[] = $this->result($article->title, 'articles.show', $article->slug, $locale, $article->excerpt);
        }

        return $results;
    }

    /**
     * @param  Builder<ArticleTranslation>  $query
     * @return Builder<ArticleTranslation>
     */
    private function publishedArticles(Builder $query, string $locale): Builder
    {
        return $query->published()->where('locale', $locale);
    }
}
