<?php

use App\Models\Article;
use App\Models\ArticleSeries;
use App\Models\AuditLog;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false]);
});

test('an editor creates and renames a series', function () {
    $this->actingAs(User::factory()->editor()->create())
        ->post(route('admin.article-series.store'), ['name' => ['en' => ' Docker from zero ', 'pl' => '']])
        ->assertSessionHasNoErrors();

    $series = ArticleSeries::query()->sole();
    expect($series->name)->toBe(['en' => 'Docker from zero']);

    $this->put(route('admin.article-series.update', $series), [
        'updated_at' => $series->updated_at->toIso8601String(),
        'name' => ['en' => 'Docker', 'pl' => 'Docker od zera'],
    ])->assertSessionHasNoErrors();

    expect($series->fresh()->nameIn('pl', 'en'))->toBe('Docker od zera')
        ->and(AuditLog::query()->where('action', 'article_series.updated')->count())->toBe(1);
});

test('the name is required in the default language', function () {
    $this->actingAs(User::factory()->editor()->create())
        ->post(route('admin.article-series.store'), ['name' => ['en' => '', 'pl' => 'Tylko po polsku']])
        ->assertSessionHasErrors('name.en');

    expect(ArticleSeries::query()->count())->toBe(0);
});

test('a stale form does not overwrite a newer name', function () {
    $series = ArticleSeries::factory()->create(['name' => ['en' => 'Current']]);

    $this->actingAs(User::factory()->editor()->create())
        ->put(route('admin.article-series.update', $series), [
            'updated_at' => now()->subDay()->toIso8601String(),
            'name' => ['en' => 'Stale'],
        ])->assertSessionHasErrors('conflict');

    expect($series->fresh()->name['en'])->toBe('Current');
});

test('a viewer lists series and changes nothing', function () {
    $series = ArticleSeries::factory()->create(['name' => ['en' => 'Kept']]);
    Article::factory()->create(['series_id' => $series->id, 'series_part' => 1]);
    $this->actingAs(User::factory()->viewer()->create());

    $this->get(route('admin.article-series.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/article-series/index')
            ->where('items.0.articlesCount', 1)
            ->where('canCreate', false));
    $this->post(route('admin.article-series.store'), ['name' => ['en' => 'New']])->assertForbidden();
    $this->put(route('admin.article-series.update', $series), ['name' => ['en' => 'New']])->assertForbidden();
    $this->delete(route('admin.article-series.destroy', $series))->assertForbidden();

    expect(ArticleSeries::query()->pluck('name')->all())->toBe([['en' => 'Kept']]);
});

test('only an administrator deletes a series and its articles stay', function () {
    $series = ArticleSeries::factory()->create();
    $article = Article::factory()->create(['series_id' => $series->id, 'series_part' => 2]);

    $this->actingAs(User::factory()->editor()->create())
        ->delete(route('admin.article-series.destroy', $series))->assertForbidden();
    $this->actingAs(User::factory()->admin()->create())
        ->delete(route('admin.article-series.destroy', $series))->assertRedirect(route('admin.article-series.index'));

    expect(ArticleSeries::query()->count())->toBe(0)
        ->and($article->fresh()->series_id)->toBeNull()
        ->and(AuditLog::query()->where('action', 'article_series.deleted')->exists())->toBeTrue();
});

test('deleting a series does not make the open article forms stale', function () {
    $series = ArticleSeries::factory()->create();
    $article = Article::factory()->create(['series_id' => $series->id, 'series_part' => 1]);
    $trashed = Article::factory()->create(['series_id' => $series->id, 'series_part' => 2]);
    $trashed->delete();
    $before = $article->fresh()->updated_at;
    $this->travel(1)->hours();

    $this->actingAs(User::factory()->admin()->create())->delete(route('admin.article-series.destroy', $series));

    expect($article->fresh()->updated_at->equalTo($before))->toBeTrue()
        ->and([$article->fresh()->series_part, Article::withTrashed()->find($trashed->id)->series_part])->toBe([null, null]);
});
