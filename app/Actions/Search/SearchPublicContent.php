<?php

namespace App\Actions\Search;

use App\Data\Search\PublicSearchResultData;
use App\Enums\SearchResultType;
use App\Models\ArticleTranslation;
use App\Models\PageTranslation;
use App\Models\Project;
use App\Models\ProjectTranslation;
use App\Models\Service;
use App\Models\ServiceTranslation;
use App\Services\Localization\LocalizationConfig;
use App\Services\Localization\LocalizedUrlGenerator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Searches what a visitor may see in one public language: published pages,
 * articles, projects and services, through Laravel Scout.
 *
 * With the `database` engine Scout queries the real tables, so the callbacks
 * below filter by language and visibility. A third-party engine would need
 * the same rules in its index (`shouldBeSearchable`) instead.
 */
class SearchPublicContent
{
    /** Shortest phrase that is searched. */
    public const int MIN_LENGTH = 2;

    private const int MAX_LENGTH = 100;

    private const int EXCERPT_LENGTH = 160;

    public function __construct(
        private readonly LocalizationConfig $config,
        private readonly LocalizedUrlGenerator $urls,
    ) {}

    /**
     * Phrase without LIKE wildcards (Scout does not escape `%`, `_`, `\`)
     * and with collapsed whitespace; empty when nothing searchable is left.
     */
    public static function normalize(string $term): string
    {
        $term = preg_replace('/[%_\\\\]+/u', ' ', $term) ?? '';
        $term = trim(preg_replace('/\s+/u', ' ', $term) ?? '');

        return mb_substr($term, 0, self::MAX_LENGTH);
    }

    public static function isSearchable(string $term): bool
    {
        return mb_strlen($term) >= self::MIN_LENGTH;
    }

    /**
     * Up to `$perType` hits of every content type, grouped by type.
     *
     * @return list<PublicSearchResultData>
     */
    public function handle(string $term, string $locale, int $perType): array
    {
        $term = self::normalize($term);

        if (! self::isSearchable($term)) {
            return [];
        }

        $isDefault = $locale === $this->config->getPublicDefault();
        $results = [];

        $pages = PageTranslation::search($term)
            ->query(fn (Builder $query) => $this->publishedPages($query, $locale))
            ->take($perType)
            ->get();
        foreach ($pages as $page) {
            $results[] = $this->result(SearchResultType::Page, $page->title, 'pages.show', $page->slug, $locale, $page->meta_description);
        }

        $articles = ArticleTranslation::search($term)
            ->query(fn (Builder $query) => $this->publishedArticles($query, $locale))
            ->take($perType)
            ->get();
        foreach ($articles as $article) {
            $results[] = $this->result(SearchResultType::Article, $article->title, 'articles.show', $article->slug, $locale, $article->excerpt);
        }

        $projects = $isDefault
            ? Project::search($term)
                ->query(fn (Builder $query) => $query->where('published', true))
                ->take($perType)
                ->get()
            : ProjectTranslation::search($term)
                ->query(fn (Builder $query) => $query
                    ->where('locale', $locale)
                    ->whereHas('project', fn (Builder $project) => $project->where('published', true)))
                ->take($perType)
                ->get();
        foreach ($projects as $project) {
            $results[] = $this->result(SearchResultType::Project, $project->name, 'projects.show', $project->slug, $locale, $project->problem);
        }

        $services = $isDefault
            ? Service::search($term)
                ->query(fn (Builder $query) => $query->where('published', true))
                ->take($perType)
                ->get()
            : ServiceTranslation::search($term)
                ->query(fn (Builder $query) => $query
                    ->where('locale', $locale)
                    ->whereHas('service', fn (Builder $service) => $service->where('published', true)))
                ->take($perType)
                ->get();
        foreach ($services as $service) {
            $results[] = $this->result(SearchResultType::Service, $service->name, 'services.show', $service->slug, $locale, $service->description);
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

    /**
     * @param  Builder<ArticleTranslation>  $query
     * @return Builder<ArticleTranslation>
     */
    private function publishedArticles(Builder $query, string $locale): Builder
    {
        return $query->published()->where('locale', $locale);
    }

    private function result(SearchResultType $type, string $title, string $route, string $slug, string $locale, ?string $text): PublicSearchResultData
    {
        $excerpt = $text === null ? '' : trim(Str::limit(strip_tags($text), self::EXCERPT_LENGTH));

        return new PublicSearchResultData(
            type: $type,
            title: $title,
            url: $this->urls->url($route, ['slug' => $slug], $locale),
            excerpt: $excerpt === '' ? null : $excerpt,
        );
    }
}
