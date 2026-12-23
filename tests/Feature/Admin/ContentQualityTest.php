<?php

use App\Data\Home\PortfolioContentData;
use App\Data\Home\PortfolioItemData;
use App\Enums\HomeSectionType;
use App\Models\ArticleCta;
use App\Models\HomeSection;
use App\Models\MediaAsset;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\PageSlugRedirect;
use App\Models\PageTranslation;
use App\Models\Redirect;
use App\Models\User;
use App\Services\Content\ContentQualityReport;
use App\Services\Content\InternalLinkChecker;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false, 'app.url' => 'https://site.test']);
});

function qualityPage(string $slug, array $attributes = [], string $state = 'published'): PageTranslation
{
    return PageTranslation::factory()->for(Page::factory())->locale('en')->{$state}()->create(['slug' => $slug, 'title' => $slug, ...$attributes]);
}

test('only internal addresses visitors cannot open are broken', function (string $href, bool $broken) {
    $target = qualityPage('live');
    qualityPage('hidden', state: 'draft');
    PageSlugRedirect::query()->create(['locale' => 'en', 'old_slug' => 'former', 'page_translation_id' => $target->id]);
    Redirect::factory()->create(['source_path' => '/old-offer', 'target' => '/live', 'is_active' => true]);

    expect(app(InternalLinkChecker::class)->isBroken($href))->toBe($broken);
})->with([
    'published page' => ['/live', false],
    'published page with query and anchor' => ['/live?a=1#b', false],
    'default locale alias' => ['/en/live', false],
    'former slug' => ['/former', false],
    'managed redirect' => ['/old-offer', false],
    'home' => ['/', false],
    'external' => ['https://example.com/nothing', false],
    'mail' => ['mailto:a@example.com', false],
    'anchor' => ['#top', false],
    'draft page' => ['/hidden', true],
    'unknown page' => ['/nowhere', true],
    'unknown deep path' => ['/a/b/c', true],
    'own host' => ['https://site.test/nowhere', true],
    'missing article' => ['/articles/nowhere', true],
]);

test('the report lists problems of published content and images', function () {
    qualityPage('complete', ['meta_description' => 'Fine', 'body' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [
        ['type' => 'text', 'text' => 'Go', 'marks' => [['type' => 'link', 'attrs' => ['href' => '/nowhere']]]],
    ]]]]]);
    qualityPage('bare', ['meta_description' => null, 'body' => null]);
    qualityPage('ignored-draft', ['meta_description' => null, 'body' => null], 'draft');
    MediaAsset::factory()->clean()->create(['alt' => null]);

    $report = app(ContentQualityReport::class)->build(User::factory()->admin()->create());
    $found = array_map(fn ($issue): string => $issue->type->value.' '.$issue->label, $report->issues);

    expect($found)->toContain('broken_link complete', 'empty_content bare', 'missing_description bare')
        ->and(implode(' ', $found))->not->toContain('ignored-draft')
        ->and(array_filter($found, fn (string $line): bool => str_starts_with($line, 'missing_alt_text')))->toHaveCount(1)
        ->and($found[0])->toBe('broken_link complete');
});

test('markdown bodies are checked for links, missing text and media references', function () {
    $image = MediaAsset::factory()->withVariants()->create(['alt' => 'A loaf']);
    $quarantined = MediaAsset::factory()->create(['alt' => 'Not clean']);

    qualityPage('markdown', [
        'meta_description' => 'Fine',
        'body' => null,
        'body_markdown' => "See [our offer](https://site.test/nowhere) and [the bakery](https://example.com/bakery).\n\n![A loaf](media:{$image->id})\n\n![Gone](media:9999)\n\n![Not clean](media:{$quarantined->id})",
    ]);
    qualityPage('markdown-code-only', [
        'meta_description' => 'Fine',
        'body' => null,
        'body_markdown' => "```php\necho 'Fresh bread';\n```",
    ]);

    $report = app(ContentQualityReport::class)->build(User::factory()->admin()->create());
    $found = array_map(fn ($issue): string => $issue->type->value.' '.$issue->label, $report->issues);
    $details = array_map(fn ($issue): string => $issue->type->value.' '.$issue->detail, $report->issues);

    expect($found)->toContain('broken_link markdown', 'missing_media markdown')
        ->and(array_values(array_filter($found, fn (string $line): bool => str_starts_with($line, 'empty_content'))))->toBe(['empty_content markdown-code-only'])
        ->and(array_filter($found, fn (string $line): bool => str_starts_with($line, 'missing_media')))->toHaveCount(2)
        ->and($details)->toContain('missing_media media:9999', 'missing_media media:'.$quarantined->id)
        ->and(implode(' ', $found))->not->toContain('example.com');
});

test('every panel user can open the report and others cannot', function () {
    $this->actingAs(User::factory()->viewer()->create())->get(route('admin.quality.index'))
        ->assertInertia(fn (Assert $assert) => $assert->component('admin/quality/index')->where('total', 0));

    $this->actingAs(User::factory()->create())->get(route('admin.quality.index'))->assertForbidden();
});

test('addresses typed into call to action boxes, menus and portfolio projects are checked', function () {
    qualityPage('live', ['meta_description' => 'Fine']);

    $cta = ArticleCta::factory()->create(['content' => [
        'en' => ['title' => 'Work with me', 'text' => 'Text', 'button_label' => 'Go', 'url' => 'https://site.test/gone-cta'],
        'pl' => ['title' => 'Współpraca', 'text' => 'Tekst', 'button_label' => 'Dalej', 'url' => '/live'],
    ]]);
    ArticleCta::factory()->create(['enabled' => false]);

    $menuItem = MenuItem::factory()->create(['label' => 'Old offer', 'url' => '/gone-menu']);
    MenuItem::factory()->create(['url' => '/live']);

    $section = HomeSection::factory()->ofType(HomeSectionType::Portfolio)->enabled()->create([
        'content' => new PortfolioContentData(items: [
            new PortfolioItemData(title: 'Shop', url: '/gone-project'),
            new PortfolioItemData(title: 'Elsewhere', url: 'https://example.com/shop'),
            new PortfolioItemData(title: 'No link'),
        ]),
    ]);
    HomeSection::factory()->ofType(HomeSectionType::Portfolio)->create([
        'locale' => 'pl',
        'content' => new PortfolioContentData(items: [new PortfolioItemData(title: 'Hidden', url: '/gone-hidden')]),
    ]);

    $issues = app(ContentQualityReport::class)->build(User::factory()->admin()->create())->issues;
    $found = array_map(fn ($issue): array => [$issue->type->value, $issue->label, $issue->locale, $issue->detail, $issue->editUrl], $issues);

    expect($found)->toBe([
        ['broken_link', 'Work with me', 'en', 'https://site.test/gone-cta', route('admin.article-ctas.edit', $cta)],
        ['broken_link', 'Old offer', 'en', '/gone-menu', route('admin.navigation.edit', $menuItem)],
        ['broken_link', 'Shop', 'en', '/gone-project', route('admin.home-sections.edit', $section)],
    ]);
});
