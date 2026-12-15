<?php

namespace App\Actions\Search;

use App\Contracts\Search\PublicSearchType;
use App\Data\Search\PublicSearchResultData;
use Illuminate\Container\Attributes\Tag;

/**
 * Searches what a visitor may see in one public language, through the
 * registered PublicSearchType sources (App\Providers\PublicSearchServiceProvider).
 *
 * With the `database` engine Scout queries the real tables, so every source
 * filters by language and visibility in its query. A third-party engine would
 * need the same rules in its index (`shouldBeSearchable`) instead.
 */
class SearchPublicContent
{
    /** Shortest phrase that is searched. */
    public const int MIN_LENGTH = 2;

    private const int MAX_LENGTH = 100;

    /**
     * @param  iterable<PublicSearchType>  $types
     */
    public function __construct(
        #[Tag(PublicSearchType::class)]
        private readonly iterable $types,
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

        $results = [];
        foreach ($this->types as $type) {
            array_push($results, ...$type->search($term, $locale, $perType));
        }

        return $results;
    }
}
