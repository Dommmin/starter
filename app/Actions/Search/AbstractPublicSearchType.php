<?php

namespace App\Actions\Search;

use App\Contracts\Search\PublicSearchType;
use App\Data\Search\PublicSearchResultData;
use App\Enums\SearchResultType;
use App\Services\Localization\LocalizationConfig;
use App\Services\Localization\LocalizedUrlGenerator;
use Illuminate\Support\Str;

/**
 * Shared logic of the public search types: the hit of one record (localized
 * URL, plain-text excerpt) and the default public language.
 */
abstract class AbstractPublicSearchType implements PublicSearchType
{
    /** Longest excerpt shown next to a hit. */
    private const int EXCERPT_LENGTH = 160;

    public function __construct(
        private readonly LocalizationConfig $config,
        private readonly LocalizedUrlGenerator $urls,
    ) {}

    abstract public function type(): SearchResultType;

    /**
     * @return list<PublicSearchResultData>
     */
    abstract public function search(string $term, string $locale, int $limit): array;

    protected function isDefaultLocale(string $locale): bool
    {
        return $locale === $this->config->getPublicDefault();
    }

    protected function result(string $title, string $route, string $slug, string $locale, ?string $text): PublicSearchResultData
    {
        $excerpt = $text === null ? '' : trim(Str::limit(strip_tags($text), self::EXCERPT_LENGTH));

        return new PublicSearchResultData(
            type: $this->type(),
            title: $title,
            url: $this->urls->url($route, ['slug' => $slug], $locale),
            excerpt: $excerpt === '' ? null : $excerpt,
        );
    }
}
