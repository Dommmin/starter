<?php

use App\Enums\PublicationStatus;
use App\Models\Article;
use App\Models\ArticleTranslation;
use App\Models\MediaAsset;
use App\Repositories\Settings\SiteSettingsRepository;
use App\Services\Seo\ArticleOgImage;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['seo.og_images' => true]);
    Storage::fake('public');
});

function ogTranslation(array $attributes = [], array $article = []): ArticleTranslation
{
    return ArticleTranslation::factory()
        ->for(Article::factory()->create($article))
        ->locale('en')
        ->published()
        ->create($attributes);
}

/** @return list<string> */
function ogFiles(): array
{
    return Storage::disk('public')->files('og/articles');
}

test('publishing an article without a cover draws a 1200 by 630 image and the page shares it', function () {
    $translation = ogTranslation(['title' => 'Zażółć gęślą jaźń & more', 'slug' => 'hello']);

    expect(ogFiles())->toHaveCount(1);

    [$width, $height, $type] = getimagesizefromstring((string) Storage::disk('public')->get(ogFiles()[0]));
    expect([$width, $height, $type])->toBe([1200, 630, IMAGETYPE_PNG]);

    $url = Storage::disk('public')->url(ogFiles()[0]);

    $this->get('/articles/'.$translation->slug)
        ->assertInertia(fn (Assert $page) => $page->where('generatedImage', $url));
});

test('a draft gets no image and unpublishing removes it', function () {
    $translation = ArticleTranslation::factory()->for(Article::factory())->locale('en')->create();

    expect(ogFiles())->toBe([]);

    $translation->update(['status' => PublicationStatus::Published, 'published_at' => now()]);
    expect(ogFiles())->toHaveCount(1);

    $translation->update(['status' => PublicationStatus::Draft]);
    expect(ogFiles())->toBe([]);
});

test('a scheduled article gets no image until its date, and rescheduling removes it', function () {
    $translation = ArticleTranslation::factory()->for(Article::factory())->locale('en')->scheduled()->create();

    expect(ogFiles())->toBe([])
        ->and(app(ArticleOgImage::class)->url($translation))->toBeNull();

    // Same as the hourly og:generate once the date has passed.
    $this->travel(2)->days();
    $this->artisan('og:generate')->assertSuccessful();
    expect(ogFiles())->toHaveCount(1);

    $translation->refresh()->update(['published_at' => now()->addWeek()]);
    expect(ogFiles())->toBe([]);
});

test('a new title replaces the file under a new address', function () {
    $translation = ogTranslation(['title' => 'First']);
    $first = ogFiles();

    $translation->update(['title' => 'Second']);

    expect(ogFiles())->toHaveCount(1)->not->toBe($first);
});

test('a chosen cover wins over the generated image', function () {
    $translation = ogTranslation();

    $translation->article->update(['cover_media_id' => MediaAsset::factory()->create()->id]);

    expect(ogFiles())->toBe([])
        ->and(app(ArticleOgImage::class)->url($translation->refresh()))->toBeNull();
});

test('trashing removes the image and restoring brings it back', function () {
    $translation = ogTranslation();
    $article = $translation->article;

    $article->delete();
    expect(ogFiles())->toBe([]);

    $article->restore();
    expect(ogFiles())->toHaveCount(1);
});

test('the command draws what is missing, for example after the site was renamed', function () {
    $translation = ogTranslation();
    $before = ogFiles();

    config(['seo.site_name' => 'Renamed']);
    app(SiteSettingsRepository::class)->forget();
    expect(app(ArticleOgImage::class)->url($translation))->toBeNull();

    $this->artisan('og:generate')->assertSuccessful();

    expect(ogFiles())->toHaveCount(1)->not->toBe($before)
        ->and(app(ArticleOgImage::class)->url($translation))->not->toBeNull();
});

test('very long titles and words still draw', function () {
    // 200 characters at most: the column limit on a real database.
    ogTranslation(['title' => str_repeat('Konstantynopolitańczykowianeczka', 3).' '.str_repeat('word ', 20).'🚀']);

    expect(ogFiles())->toHaveCount(1);
});

test('nothing is drawn when the feature is off', function () {
    config(['seo.og_images' => false]);

    ogTranslation();
    $this->artisan('og:generate')->assertSuccessful();

    expect(ogFiles())->toBe([]);
});

test('the article list shows the drawn image of an article without a cover', function () {
    ogTranslation(['title' => 'No cover', 'slug' => 'no-cover']);
    $url = Storage::disk('public')->url(ogFiles()[0]);

    $this->get('/articles')
        ->assertInertia(fn (Assert $page) => $page
            ->where('items.0.cover.src', $url)
            ->where('items.0.cover.width', 1200)
            ->where('items.0.cover.height', 630));
});
