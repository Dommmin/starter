<?php

namespace App\Actions\Content;

use App\Enums\PublicationStatus;
use App\Models\ArticleTranslation;
use Illuminate\Support\Collection;

/**
 * Compares exported publication instants with the live article translations
 * (articles in the trash are invisible to the model scope). Read only, and
 * one query to the domain tables no matter how many rows are checked.
 */
final class AuditBlogDates
{
    /**
     * @param  list<array{line: int, locale: string, slug: string, timestamp: int}>  $rows
     * @return list<array{line: int, result: string}>
     */
    public function handle(array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $translations = ArticleTranslation::query()
            ->whereIn('locale', array_values(array_unique(array_column($rows, 'locale'))))
            ->whereIn('slug', array_values(array_unique(array_column($rows, 'slug'))))
            ->get(['locale', 'slug', 'status', 'published_at'])
            ->groupBy(fn (ArticleTranslation $translation): string => $translation->locale."\0".$translation->slug);

        return array_map(
            fn (array $row): array => [
                'line' => $row['line'],
                'result' => $this->classify($row['timestamp'], $translations->get($row['locale']."\0".$row['slug'])),
            ],
            $rows,
        );
    }

    /**
     * Result for one row given the translations stored under its exact
     * locale and slug. First matching condition wins. Pure: no queries.
     *
     * @param  Collection<int, ArticleTranslation>|null  $matches
     */
    public function classify(int $timestamp, ?Collection $matches): string
    {
        if ($matches === null || $matches->isEmpty()) {
            return 'missing';
        }

        if ($matches->count() > 1) {
            return 'ambiguous';
        }

        $translation = $matches->first();

        if ($translation->status !== PublicationStatus::Published) {
            return 'unpublished';
        }

        if ($translation->published_at === null) {
            return 'no_date';
        }

        return $translation->published_at->getTimestamp() === $timestamp ? 'ok' : 'date_mismatch';
    }
}
