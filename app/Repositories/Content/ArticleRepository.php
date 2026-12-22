<?php

namespace App\Repositories\Content;

use App\Contracts\Search\AdminSearchSource;
use App\Data\Admin\Dashboard\ContentStatusCountsData;
use App\Data\Admin\Dashboard\PublishingData;
use App\Data\Admin\Dashboard\PublishingDayData;
use App\Data\Admin\Search\AdminSearchResultData;
use App\Enums\PublicationStatus;
use App\Models\Article;
use App\Models\ArticleSeries;
use App\Models\ArticleSlugRedirect;
use App\Models\ArticleTranslation;
use App\Models\Tag;
use App\Support\Search\LikeSearch;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Named read queries of the Content module for articles.
 */
class ArticleRepository implements AdminSearchSource
{
    /**
     * Base query of the admin article list. The list definition in
     * ListArticlesRequest joins the translation of the selected content locale.
     *
     * @return Builder<Article>
     */
    public function adminListQuery(): Builder
    {
        return Article::query()
            ->select('articles.*')
            ->with('translations');
    }

    /**
     * Load an article with every translation, its cover and tags for the
     * editor.
     */
    public function forEditor(Article $article): Article
    {
        return $article->load(['translations', 'cover', 'tags']);
    }

    /**
     * Newest visible translations of the given locale for the public list,
     * optionally only articles with the given tag; with cover and tags.
     *
     * @return LengthAwarePaginator<int, ArticleTranslation>
     */
    public function publishedPage(string $locale, int $perPage, ?Tag $tag = null): LengthAwarePaginator
    {
        return ArticleTranslation::query()
            ->published()
            ->where('locale', $locale)
            ->when($tag !== null, fn (Builder $query) => $query->whereHas(
                'article.tags',
                fn (Builder $tags) => $tags->whereKey($tag?->id),
            ))
            ->with(['article.cover', 'article.tags'])
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * The newest visible translations of the given locale, same order as
     * publishedPage() but independent of the `page` query parameter (home
     * page teaser).
     *
     * @return Collection<int, ArticleTranslation>
     */
    public function latestPublished(string $locale, int $limit): Collection
    {
        return ArticleTranslation::query()
            ->published()
            ->where('locale', $locale)
            ->with('article.cover')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Visible translations of a series in one language, by part number.
     *
     * @return Collection<int, ArticleTranslation>
     */
    public function seriesParts(ArticleSeries $series, string $locale): Collection
    {
        return ArticleTranslation::query()
            ->published()
            ->where('locale', $locale)
            ->whereHas('article', fn (Builder $query) => $query->where('series_id', $series->id))
            ->with('article')
            ->orderBy(Article::query()->select('series_part')->whereColumn('articles.id', 'article_translations.article_id'))
            ->orderBy('article_id')
            ->get();
    }

    /**
     * Visible translations sharing tags with the article, the most shared
     * tags first, then the newest. Empty for an article without tags.
     *
     * @return Collection<int, ArticleTranslation>
     */
    public function related(ArticleTranslation $translation, int $limit): Collection
    {
        $tagIds = $translation->article->tags->modelKeys();

        if ($tagIds === []) {
            return new Collection;
        }

        return ArticleTranslation::query()
            ->published()
            ->where('locale', $translation->locale)
            ->where('article_id', '!=', $translation->article_id)
            ->whereHas('article.tags', fn (Builder $tags) => $tags->whereKey($tagIds))
            ->orderByDesc(DB::table('article_tag')
                ->selectRaw('count(*)')
                ->whereColumn('article_tag.article_id', 'article_translations.article_id')
                ->whereIn('article_tag.tag_id', $tagIds))
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Whether the public can read this article in the given language.
     */
    public function isPublished(int $articleId, string $locale): bool
    {
        return ArticleTranslation::query()
            ->published()
            ->where('article_id', $articleId)
            ->where('locale', $locale)
            ->exists();
    }

    /**
     * The visible article published right before or after this one in the
     * same language; the id orders articles published at the same moment.
     */
    public function neighbour(ArticleTranslation $translation, bool $newer): ?ArticleTranslation
    {
        $publishedAt = $translation->published_at;

        if ($publishedAt === null) {
            return null;
        }

        $operator = $newer ? '>' : '<';
        $direction = $newer ? 'asc' : 'desc';

        return ArticleTranslation::query()
            ->published()
            ->where('locale', $translation->locale)
            ->where(fn (Builder $query) => $query
                ->where('published_at', $operator, $publishedAt)
                ->orWhere(fn (Builder $same) => $same
                    ->where('published_at', $publishedAt)
                    ->where('id', $operator, $translation->id)))
            ->orderBy('published_at', $direction)
            ->orderBy('id', $direction)
            ->first();
    }

    /**
     * Find the saved translation of the article in the given locale, with
     * its cover, regardless of its publication state or date (signed admin
     * preview only).
     */
    public function findForPreview(Article $article, string $locale): ?ArticleTranslation
    {
        return $article->translations()
            ->where('locale', $locale)
            ->with(['article.cover', 'article.tags'])
            ->first();
    }

    /**
     * Find the translation visitors may see at the given locale and slug,
     * with its cover and sibling translations for language alternates.
     */
    public function findPublishedTranslation(string $locale, string $slug): ?ArticleTranslation
    {
        return ArticleTranslation::query()
            ->published()
            ->where('locale', $locale)
            ->where('slug', $slug)
            ->with(['article.cover', 'article.tags', 'article.translations' => fn ($query) => $query->published()])
            ->first();
    }

    /**
     * Find the visible translation a former slug redirects to in the given
     * locale. A redirect to a draft or scheduled translation resolves to null.
     */
    public function findPublishedRedirectTarget(string $locale, string $oldSlug): ?ArticleTranslation
    {
        return ArticleTranslation::query()
            ->published()
            ->where('locale', $locale)
            ->whereIn('id', ArticleSlugRedirect::query()
                ->select('article_translation_id')
                ->where('locale', $locale)
                ->where('old_slug', $oldSlug))
            ->first();
    }

    /**
     * Articles with at least one visible translation, each with only its
     * visible translations loaded. Drafts and scheduled translations never
     * reach the sitemap.
     *
     * @return Collection<int, Article>
     */
    public function publishedForSitemap(): Collection
    {
        return Article::query()
            ->whereHas('translations', function (Builder $query): void {
                /** @var Builder<ArticleTranslation> $query */
                $query->published()->where('noindex', false);
            })
            ->with(['translations' => fn ($query) => $query->published()->where('noindex', false)->orderBy('locale')])
            ->orderBy('id')
            ->get();
    }

    /**
     * Publication state counts of the article translations in one language,
     * computed in a single aggregate query.
     */
    public function statusCounts(string $locale, CarbonInterface $now): ContentStatusCountsData
    {
        $published = PublicationStatus::Published->value;

        /** @var object{published: int|string, drafts: int|string, scheduled: int|string}|null $row */
        $row = ArticleTranslation::query()
            ->where('locale', $locale)
            ->toBase()
            ->selectRaw('count(case when status = ? and published_at <= ? then 1 end) as published', [$published, $now])
            ->selectRaw('count(case when status = ? then 1 end) as drafts', [PublicationStatus::Draft->value])
            ->selectRaw('count(case when status = ? and (published_at is null or published_at > ?) then 1 end) as scheduled', [$published, $now])
            ->first();

        return new ContentStatusCountsData(
            published: (int) ($row->published ?? 0),
            drafts: (int) ($row->drafts ?? 0),
            scheduled: (int) ($row->scheduled ?? 0),
        );
    }

    /**
     * Publishing pace in one language: articles that went live in the last
     * `$days` days, in the window before, and the next scheduled one.
     */
    public function publishing(string $locale, CarbonInterface $now, int $days): PublishingData
    {
        $now = $now->toImmutable();
        $published = PublicationStatus::Published->value;
        $translations = ArticleTranslation::query()->where('locale', $locale)->where('status', $published);

        /** @var object{recent: int|string, previous: int|string}|null $row */
        $row = (clone $translations)
            ->toBase()
            ->selectRaw('count(case when published_at > ? and published_at <= ? then 1 end) as recent', [$now->subDays($days), $now])
            ->selectRaw('count(case when published_at > ? and published_at <= ? then 1 end) as previous', [$now->subDays($days * 2), $now->subDays($days)])
            ->first();
        $next = (clone $translations)->where('published_at', '>', $now)->min('published_at');

        return new PublishingData(
            recent: (int) ($row->recent ?? 0),
            previous: (int) ($row->previous ?? 0),
            days: $days,
            nextScheduledAt: $next === null ? null : CarbonImmutable::parse((string) $next)->toIso8601String(),
        );
    }

    /**
     * Articles in one language going live within the next `$hours` hours.
     */
    public function scheduledWithin(string $locale, CarbonInterface $now, int $hours): int
    {
        return ArticleTranslation::query()
            ->where('locale', $locale)
            ->where('status', PublicationStatus::Published->value)
            ->where('published_at', '>', $now)
            ->where('published_at', '<=', $now->toImmutable()->addHours($hours))
            ->count();
    }

    /**
     * Article drafts in one language nobody changed for `$days` days.
     */
    public function staleDrafts(string $locale, CarbonInterface $now, int $days): int
    {
        return ArticleTranslation::query()
            ->where('locale', $locale)
            ->where('status', PublicationStatus::Draft->value)
            ->where('updated_at', '<', $now->toImmutable()->subDays($days))
            ->count();
    }

    /**
     * Newest articles first, drafts included (content API).
     *
     * @return LengthAwarePaginator<int, Article>
     */
    public function apiPage(int $perPage): LengthAwarePaginator
    {
        return Article::query()->with('translations')->latest('id')->paginate($perPage);
    }

    /**
     * Every series with the part numbers already used (content API).
     *
     * @return Collection<int, ArticleSeries>
     */
    public function allSeriesWithParts(): Collection
    {
        return ArticleSeries::query()->with('articles:id,series_id,series_part')->orderBy('id')->get();
    }

    public function model(): string
    {
        return Article::class;
    }

    public function openAbility(): string
    {
        return 'view';
    }

    /**
     * Articles with a translation whose title or slug contains the term,
     * named by the most recently changed matching translation.
     */
    public function search(string $term, int $limit): array
    {
        $query = ArticleTranslation::query()->orderByDesc('updated_at')->orderByDesc('id');
        LikeSearch::apply($query, ['title', 'slug'], $term);

        $results = [];
        foreach ($query->limit($limit * 4)->get()->unique('article_id')->take($limit) as $translation) {
            $results[] = new AdminSearchResultData(
                type: 'articles',
                id: $translation->article_id,
                label: $translation->title,
                description: mb_strtoupper($translation->locale).' · '.$translation->slug,
                url: route('admin.articles.edit', $translation->article_id),
            );
        }

        return $results;
    }

    /**
     * Articles published per day of the last `$days` days (today included),
     * oldest first, with empty days present. Counted in PHP so the query
     * stays portable across databases.
     *
     * @return list<PublishingDayData>
     */
    public function publishedPerDay(string $locale, CarbonInterface $now, int $days): array
    {
        $now = $now->toImmutable();
        $start = $now->startOfDay()->subDays($days - 1);
        $counts = collect(range(0, $days - 1))
            ->mapWithKeys(fn (int $offset): array => [$start->addDays($offset)->toDateString() => 0])
            ->all();

        ArticleTranslation::query()
            ->where('locale', $locale)
            ->where('status', PublicationStatus::Published->value)
            ->where('published_at', '>=', $start)
            ->where('published_at', '<=', $now)
            ->get(['published_at'])
            ->each(function (ArticleTranslation $translation) use (&$counts): void {
                $date = $translation->published_at?->toDateString();

                if ($date !== null && isset($counts[$date])) {
                    $counts[$date]++;
                }
            });

        return array_map(
            fn (string $date, int $count): PublishingDayData => new PublishingDayData($date, $count),
            array_keys($counts),
            $counts,
        );
    }
}
