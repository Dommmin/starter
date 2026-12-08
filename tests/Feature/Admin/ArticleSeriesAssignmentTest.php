<?php

use App\Models\Article;
use App\Models\ArticleSeries;
use App\Models\ArticleTranslation;
use App\Models\AuditLog;
use App\Models\User;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false]);
    $this->actingAs(User::factory()->editor()->create());
});

/**
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function seriesArticlePayload(Article $article, array $extra = []): array
{
    return [
        'updated_at' => $article->updated_at->toIso8601String(),
        'translations' => ['en' => ['title' => 'Title', 'slug' => "article-{$article->id}", 'status' => 'draft']],
        ...$extra,
    ];
}

test('an article is created and updated with its series and part', function () {
    $series = ArticleSeries::factory()->create();

    $this->post(route('admin.articles.store'), [
        'series_id' => $series->id,
        'series_part' => 2,
        'translations' => ['en' => ['title' => 'Second', 'slug' => 'second', 'status' => 'draft']],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $article = Article::query()->sole();
    expect([$article->series_id, $article->series_part])->toBe([$series->id, 2]);

    $this->put(route('admin.articles.update', $article), seriesArticlePayload($article, [
        'series_id' => $series->id,
        'series_part' => 3,
    ]))->assertSessionHasNoErrors();

    expect($article->fresh()->series_part)->toBe(3)
        ->and(AuditLog::query()->where('action', 'article.updated')->latest('id')->first()->changes)->toHaveKey('series');
});

test('a series needs a part and no series clears it', function () {
    $series = ArticleSeries::factory()->create();
    $article = Article::factory()->create(['series_id' => $series->id, 'series_part' => 1]);

    $this->put(route('admin.articles.update', $article), seriesArticlePayload($article, [
        'series_id' => $series->id,
        'series_part' => null,
    ]))->assertSessionHasErrors('series_part');

    $this->put(route('admin.articles.update', $article), seriesArticlePayload($article, [
        'series_id' => null,
        'series_part' => 7,
    ]))->assertSessionHasNoErrors();

    expect([$article->fresh()->series_id, $article->fresh()->series_part])->toBe([null, null]);
});

test('a part number is used once per series and a trashed article frees it', function () {
    $series = ArticleSeries::factory()->create();
    $taken = Article::factory()->create(['series_id' => $series->id, 'series_part' => 1]);
    $article = Article::factory()->create();

    $this->put(route('admin.articles.update', $article), seriesArticlePayload($article, [
        'series_id' => $series->id,
        'series_part' => 1,
    ]))->assertSessionHasErrors('series_part');

    expect($article->fresh()->series_id)->toBeNull();

    $taken->delete();

    $this->put(route('admin.articles.update', $article), seriesArticlePayload($article, [
        'series_id' => $series->id,
        'series_part' => 1,
    ]))->assertSessionHasNoErrors();

    expect($article->fresh()->series_part)->toBe(1);
});

test('a request without series fields keeps the assignment', function () {
    $series = ArticleSeries::factory()->create();
    $article = Article::factory()->create(['series_id' => $series->id, 'series_part' => 4]);

    $this->put(route('admin.articles.update', $article), seriesArticlePayload($article))->assertSessionHasNoErrors();

    expect([$article->fresh()->series_id, $article->fresh()->series_part])->toBe([$series->id, 4]);
});

test('a duplicate leaves the series', function () {
    $series = ArticleSeries::factory()->create();
    $article = Article::factory()->create(['series_id' => $series->id, 'series_part' => 1]);
    ArticleTranslation::factory()->create(['article_id' => $article->id, 'locale' => 'en']);

    $this->post(route('admin.articles.duplicate', $article))->assertSessionHasNoErrors();

    $copy = Article::query()->latest('id')->first();
    expect($copy->id)->not->toBe($article->id)
        ->and([$copy->series_id, $copy->series_part])->toBe([null, null]);
});

test('a series deleted in the meantime is rejected', function () {
    $series = ArticleSeries::factory()->create();
    $article = Article::factory()->create();
    $id = $series->id;
    $series->delete();

    $this->put(route('admin.articles.update', $article), seriesArticlePayload($article, [
        'series_id' => $id,
        'series_part' => 1,
    ]))->assertSessionHasErrors('series_id');

    expect($article->fresh()->series_id)->toBeNull();
});

test('an article with a doubled number can be edited but not given a taken one', function () {
    $series = ArticleSeries::factory()->create();
    Article::factory()->create(['series_id' => $series->id, 'series_part' => 1]);
    Article::factory()->create(['series_id' => $series->id, 'series_part' => 2]);
    // Restoring from the trash can bring back a number reused in the meantime.
    $article = Article::factory()->create(['series_id' => $series->id, 'series_part' => 1]);

    $this->put(route('admin.articles.update', $article), seriesArticlePayload($article, [
        'series_id' => $series->id,
        'series_part' => 1,
    ]))->assertSessionHasNoErrors();

    $this->put(route('admin.articles.update', $article), seriesArticlePayload($article->fresh(), [
        'series_id' => $series->id,
        'series_part' => 2,
    ]))->assertSessionHasErrors('series_part');
});
