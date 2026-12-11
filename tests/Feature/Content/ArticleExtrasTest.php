<?php

use App\Actions\Content\BuildArticleExtras;
use App\Actions\Content\BuildContentExport;
use App\Models\Article;
use App\Models\ArticleCta;
use App\Models\ArticleSeries;
use App\Models\ArticleTranslation;
use App\Models\SiteSetting;
use App\Models\Tag;
use App\Models\User;
use App\Repositories\Settings\SiteSettingsRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * A visible article in one language, optionally in a series and tagged.
 *
 * @param  array<string, mixed>  $article
 * @param  list<Tag>  $tags
 */
function extrasArticle(string $title, ?DateTimeInterface $at = null, array $article = [], array $tags = [], string $locale = 'en'): ArticleTranslation
{
    $record = Article::factory()->create($article);
    $record->tags()->sync(array_map(fn (Tag $tag): int => $tag->id, $tags));

    return ArticleTranslation::factory()->published($at ?? now()->subDay())->locale($locale)->create([
        'article_id' => $record->id,
        'title' => $title,
        'slug' => str($title)->slug()->toString(),
    ]);
}

function extrasOf(ArticleTranslation $translation, bool $preview = false): array
{
    return app(BuildArticleExtras::class)->handle($translation->fresh(), '<p>Short text</p>', null, $preview)->toArray();
}

/**
 * Drafts, scheduled, trashed and foreign-language neighbours that share the
 * series and tag but must never be listed.
 */
function hiddenExtrasArticles(ArticleSeries $series, Tag $tag): void
{
    foreach (['draft' => 2, 'scheduled' => 3, 'trashed' => 4, 'foreign' => 5] as $kind => $part) {
        $record = Article::factory()->create(['series_id' => $series->id, 'series_part' => $part]);
        $record->tags()->sync([$tag->id]);
        $factory = ArticleTranslation::factory()->state(['article_id' => $record->id, 'title' => $kind, 'slug' => $kind]);

        match ($kind) {
            'draft' => $factory->draft()->create(),
            'scheduled' => $factory->scheduled()->create(),
            'trashed' => $factory->published(now()->subDay())->create(),
            'foreign' => $factory->published(now()->subDay())->locale('pl')->create(),
        };

        if ($kind === 'trashed') {
            $record->delete();
        }
    }
}

test('series, related and neighbours list only visible articles of the same language', function () {
    $series = ArticleSeries::factory()->create(['name' => ['en' => 'Docker']]);
    $tag = Tag::factory()->create();
    $first = extrasArticle('First', now()->subDays(3), ['series_id' => $series->id, 'series_part' => 1], [$tag]);
    $current = extrasArticle('Current', now()->subDays(2), ['series_id' => $series->id, 'series_part' => 6], [$tag]);
    hiddenExtrasArticles($series, $tag);

    $extras = extrasOf($current);

    expect($extras['series']['name'])->toBe('Docker')
        ->and(array_column($extras['series']['parts'], 'title'))->toBe(['First', 'Current'])
        ->and(array_column($extras['series']['parts'], 'isCurrent'))->toBe([false, true])
        ->and($extras['series']['parts'][0]['url'])->toEndWith('/articles/first')
        ->and(array_column($extras['related'], 'title'))->toBe(['First'])
        ->and($extras['previous']['title'])->toBe($first->title)
        ->and($extras['next'])->toBeNull();
});

test('related articles are ordered by shared tags and then date, three at most', function () {
    [$a, $b, $c] = Tag::factory()->count(3)->create()->all();
    $current = extrasArticle('Current', now()->subDay(), tags: [$a, $b]);
    extrasArticle('One tag new', now()->subDays(2), tags: [$a]);
    extrasArticle('Two tags old', now()->subDays(9), tags: [$a, $b]);
    extrasArticle('One tag old', now()->subDays(8), tags: [$b]);
    extrasArticle('One tag oldest', now()->subDays(10), tags: [$b]);
    extrasArticle('Other', now()->subDays(2), tags: [$c]);

    expect(array_column(extrasOf($current)['related'], 'title'))->toBe(['Two tags old', 'One tag new', 'One tag old'])
        ->and(extrasOf(extrasArticle('Untagged'))['related'])->toBe([]);
});

test('articles published at the same moment are walked without a loop', function () {
    $at = CarbonImmutable::parse('2026-01-10 10:00:00');
    $translations = [extrasArticle('A', $at), extrasArticle('B', $at), extrasArticle('C', $at)];

    [$a, $b, $c] = array_map(fn (ArticleTranslation $translation): array => extrasOf($translation), $translations);

    expect([$a['previous'], $a['next']['title']])->toBe([null, 'B'])
        ->and([$b['previous']['title'], $b['next']['title']])->toBe(['A', 'C'])
        ->and([$c['previous']['title'], $c['next']])->toBe(['B', null]);
});

test('a series with one visible part has no box', function () {
    $series = ArticleSeries::factory()->create();
    $current = extrasArticle('Alone', article: ['series_id' => $series->id, 'series_part' => 1]);

    expect(extrasOf($current)['series'])->toBeNull();
});

test('a preview shows only the reading time', function () {
    $series = ArticleSeries::factory()->create();
    $tag = Tag::factory()->create();
    extrasArticle('Older', now()->subDays(3), ['series_id' => $series->id, 'series_part' => 1], [$tag]);
    $current = extrasArticle('Current', article: ['series_id' => $series->id, 'series_part' => 2], tags: [$tag]);

    expect(extrasOf($current, preview: true))->toMatchArray([
        'readingMinutes' => 1, 'series' => null, 'related' => [], 'previous' => null, 'next' => null,
    ]);
});

test('site settings switch the elements off', function () {
    $tag = Tag::factory()->create();
    extrasArticle('Older', now()->subDays(3), tags: [$tag]);
    $current = extrasArticle('Current', tags: [$tag]);

    SiteSetting::factory()->create()->forceFill([
        'article_display' => ['reading_time' => false, 'related' => false, 'neighbours' => false],
    ])->save();
    app(SiteSettingsRepository::class)->forget();

    expect(extrasOf($current))->toMatchArray([
        'readingMinutes' => null, 'related' => [], 'previous' => null, 'next' => null,
    ]);
});

test('the public page receives the extras', function () {
    extrasArticle('Older', now()->subDays(3));
    $current = extrasArticle('Current');

    $this->get("/articles/{$current->slug}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('articles/show')
        ->where('extras.readingMinutes', 1)
        ->where('extras.previous.title', 'Older'));
});

test('queries do not grow with the number of series parts', function () {
    $series = ArticleSeries::factory()->create();
    $tag = Tag::factory()->create();
    $current = extrasArticle('Current', article: ['series_id' => $series->id, 'series_part' => 1], tags: [$tag]);
    extrasArticle('Second', article: ['series_id' => $series->id, 'series_part' => 2], tags: [$tag]);

    $count = function () use ($current): int {
        extrasOf($current);
        DB::flushQueryLog();
        DB::enableQueryLog();
        extrasOf($current);

        return count(DB::getQueryLog());
    };

    $before = $count();

    foreach (range(3, 8) as $part) {
        extrasArticle("Part {$part}", article: ['series_id' => $series->id, 'series_part' => $part], tags: [$tag]);
    }

    expect($count())->toBe($before);
});

test('the table of contents lists headings unless it is switched off', function () {
    $current = extrasArticle('Current');
    $html = '<h2>One</h2><h2>Two</h2><h2>Three</h2>';
    $headings = fn (): array => app(BuildArticleExtras::class)->handle($current->fresh(), $html, null)->headings;

    expect($headings())->toBe(['One', 'Two', 'Three']);

    SiteSetting::factory()->create()->forceFill(['article_display' => ['toc' => false]])->save();
    app(SiteSettingsRepository::class)->forget();

    expect($headings())->toBe([]);
});

test('the content export keeps series, parts and call to action boxes', function () {
    $series = ArticleSeries::factory()->create(['name' => ['en' => 'Docker']]);
    $tag = Tag::factory()->create();
    $article = Article::factory()->create(['series_id' => $series->id, 'series_part' => 3]);
    $cta = ArticleCta::factory()->default()->create(['sort_order' => 2]);
    $cta->tags()->attach($tag);

    $export = json_decode((string) json_encode(app(BuildContentExport::class)->handle(User::factory()->admin()->create())), true);

    expect($export['articles'][0])->toMatchArray(['id' => $article->id, 'series_id' => $series->id, 'series_part' => 3])
        ->and($export['article_series'])->toBe([['id' => $series->id, 'name' => ['en' => 'Docker']]])
        ->and($export['article_ctas'][0])->toMatchArray([
            'id' => $cta->id, 'content' => $cta->content, 'is_default' => true, 'enabled' => true, 'sort_order' => 2, 'tag_ids' => [$tag->id],
        ]);
});

test('the article list shows the reading time of either body format and obeys the switch', function (bool $enabled, ?int $minutes) {
    $words = trim(str_repeat('word ', 450));
    ArticleTranslation::factory()->published(now()->subDay())->create([
        'body' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $words]]]]],
    ]);
    ArticleTranslation::factory()->published(now()->subDays(2))->create(['body' => null, 'body_markdown' => $words]);
    SiteSetting::factory()->create()->forceFill(['article_display' => ['reading_time' => $enabled]])->save();
    app(SiteSettingsRepository::class)->forget();

    $this->get('/articles')->assertInertia(fn (Assert $page) => $page
        ->where('items.0.readingMinutes', $minutes)
        ->where('items.1.readingMinutes', $minutes));
})->with([
    'switched on' => [true, 3],
    'switched off' => [false, null],
]);

test('the updated date shows only for a change made more than a day after publication', function (int $hoursLater, bool $shown) {
    $current = extrasArticle('Current', CarbonImmutable::parse('2026-01-10 10:00:00'));
    $changedAt = CarbonImmutable::parse('2026-01-10 10:00:00')->addHours($hoursLater);
    DB::table('article_translations')->where('id', $current->id)->update(['updated_at' => $changedAt]);

    expect(extrasOf($current)['updatedAt'])->toBe($shown ? $changedAt->toIso8601String() : null);
})->with([
    'edited before publication' => [-48, false],
    'fixed the same day' => [23, false],
    'updated later' => [25, true],
]);

test('site settings switch the updated date and the author off', function () {
    $current = extrasArticle('Current', now()->subDays(10));

    expect(extrasOf($current))->toMatchArray(['showAuthor' => true])
        ->and(extrasOf($current)['updatedAt'])->not->toBeNull();

    SiteSetting::factory()->create()->forceFill(['article_display' => ['updated_at' => false, 'author' => false]])->save();
    app(SiteSettingsRepository::class)->forget();

    expect(extrasOf($current))->toMatchArray(['updatedAt' => null, 'showAuthor' => false]);
});
