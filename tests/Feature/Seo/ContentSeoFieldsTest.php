<?php

use App\Models\ArticleTranslation;
use App\Models\MediaAsset;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false]);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function seoTranslationInput(array $overrides = []): array
{
    return [
        'title' => 'About us',
        'slug' => 'about-us',
        'meta_description' => 'Short summary.',
        'status' => 'published',
        ...$overrides,
    ];
}

test('an editor saves the seo fields of a page and of an article', function (string $route, string $model) {
    $editor = User::factory()->editor()->create();
    $image = MediaAsset::factory()->withVariants()->create();

    $this->actingAs($editor)->post(route($route), [
        'translations' => [
            'en' => seoTranslationInput([
                'seo_title' => 'About the company',
                'focus_keyword' => 'company',
                'noindex' => true,
                'og_image_media_id' => $image->id,
            ]),
        ],
    ])->assertSessionHasNoErrors();

    $translation = $model::query()->sole();

    expect($translation->seo_title)->toBe('About the company')
        ->and($translation->focus_keyword)->toBe('company')
        ->and($translation->noindex)->toBeTrue()
        ->and($translation->og_image_media_id)->toBe($image->id);
})->with([
    'page' => ['admin.pages.store', PageTranslation::class],
    'article' => ['admin.articles.store', ArticleTranslation::class],
]);

test('a sharing image has to be a clean image with variants', function (string $route) {
    $editor = User::factory()->editor()->create();
    $quarantined = MediaAsset::factory()->create();

    $this->actingAs($editor)->post(route($route), [
        'translations' => ['en' => seoTranslationInput(['og_image_media_id' => $quarantined->id])],
    ])->assertSessionHasErrors('translations.en.og_image_media_id');

    expect(PageTranslation::query()->count() + ArticleTranslation::query()->count())->toBe(0);
})->with(['admin.pages.store', 'admin.articles.store']);

test('the public page uses the seo title and sharing image', function () {
    $image = MediaAsset::factory()->withVariants()->create();
    PageTranslation::factory()->published()->create([
        'locale' => 'en',
        'slug' => 'about-us',
        'title' => 'About us',
        'seo_title' => 'About the company',
        'og_image_media_id' => $image->id,
    ]);

    $this->get('/about-us')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('title', 'About us')
        ->where('seoTitle', 'About the company')
        ->where('noindex', false)
        ->where('ogImage', fn (?string $url) => is_string($url) && str_starts_with($url, 'http'))
    );
});

test('a hidden translation leaves the sitemap, llms.txt and hreflang', function () {
    $page = Page::factory()->create();
    PageTranslation::factory()->for($page)->published()->create(['locale' => 'en', 'slug' => 'visible-page']);
    PageTranslation::factory()->for($page)->published()->create(['locale' => 'pl', 'slug' => 'ukryta-strona', 'noindex' => true]);
    ArticleTranslation::factory()->published()->create(['slug' => 'hidden-article', 'noindex' => true]);

    $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();
    $llms = $this->get('/llms.txt')->assertOk()->getContent();

    expect($sitemap)->toContain('visible-page')
        ->not->toContain('ukryta-strona')
        ->not->toContain('hidden-article')
        ->and($llms)->toContain('visible-page')
        ->not->toContain('ukryta-strona')
        ->not->toContain('hidden-article');

    $this->get('/visible-page')->assertInertia(fn (Assert $inertia) => $inertia
        ->has('alternates.en')
        ->missing('alternates.pl')
        // The language switcher still offers the hidden version to visitors.
        ->has('i18n.alternateUrls.pl')
    );
});

test('the editor receives the saved seo fields', function () {
    $editor = User::factory()->editor()->create();
    $translation = PageTranslation::factory()->create([
        'locale' => 'en',
        'seo_title' => 'Saved title',
        'focus_keyword' => 'saved',
        'noindex' => true,
    ]);

    $this->actingAs($editor)->get(route('admin.pages.edit', $translation->page_id))
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->where('page.translations.en.seoTitle', 'Saved title')
            ->where('page.translations.en.focusKeyword', 'saved')
            ->where('page.translations.en.noindex', true)
            ->where('page.translations.en.ogImageMediaId', null)
        );
});

test('duplicating a page keeps its seo fields', function () {
    $editor = User::factory()->editor()->create();
    $translation = PageTranslation::factory()->create(['locale' => 'en', 'seo_title' => 'Copied', 'noindex' => true]);

    $this->actingAs($editor)->post(route('admin.pages.duplicate', $translation->page_id))->assertSessionHasNoErrors();

    expect(PageTranslation::query()->where('seo_title', 'Copied')->where('noindex', true)->count())->toBe(2);
});

test('a hidden translation is not asked for a search description', function () {
    $editor = User::factory()->editor()->create();
    PageTranslation::factory()->published()->create(['locale' => 'en', 'meta_description' => null, 'noindex' => true]);

    $this->actingAs($editor)->get(route('admin.quality.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('issues', fn ($issues) => collect($issues)->where('type', 'missing_description')->isEmpty())
        );
});
