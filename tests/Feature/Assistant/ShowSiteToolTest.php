<?php

use App\Ai\Agents\SiteBuilderAgent;
use App\Ai\Tools\Chat\ChatToolContext;
use App\Ai\Tools\Chat\ShowSiteTool;
use App\Enums\HomeSectionType;
use App\Enums\MenuLocation;
use App\Models\ChangeSet;
use App\Models\HomeSection;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\SiteSetting;
use App\Models\SiteSettingTranslation;
use App\Models\User;
use App\Services\Localization\LocalizationConfig;
use App\Support\Content\LegalPages;
use Database\Seeders\HomeSectionSeeder;
use Laravel\Ai\Tools\Request;

function showSiteContext(User $user, string $locale = 'en'): ChatToolContext
{
    return new ChatToolContext($user, ChangeSet::factory()->create(['user_id' => $user->id]), $locale);
}

function showSiteRaw(ChatToolContext $context): string
{
    return (string) (new ShowSiteTool($context))->handle(new Request([]));
}

/**
 * @return array<string, mixed>
 */
function showSite(ChatToolContext $context): array
{
    [, $json] = explode("\n", showSiteRaw($context), 2);

    return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
}

test('it returns name, tagline, footer and home sections with their writable fields', function () {
    $setting = SiteSetting::factory()->create(['site_name' => 'Pracownia Test', 'contact_email' => 'kontakt@example.test']);
    SiteSettingTranslation::factory()->for($setting)->create(['locale' => 'en', 'tagline' => 'Our tagline', 'footer_text' => 'Our footer']);
    $hero = HomeSection::factory()->create(['locale' => 'en', 'type' => HomeSectionType::Hero, 'enabled' => true]);
    HomeSection::factory()->create(['locale' => 'pl', 'type' => HomeSectionType::Cta]);

    $output = showSite(showSiteContext(User::factory()->admin()->create()));
    $sections = collect($output['homeSections'])->keyBy('id');

    expect($output['siteName'])->toBe('Pracownia Test')
        ->and($output['tagline'])->toBe('Our tagline')
        ->and($output['footerText'])->toBe('Our footer')
        ->and($output['contact']['email'])->toBe('kontakt@example.test')
        ->and($output['locales'])->toHaveKeys(['default', 'public'])
        ->and($output['counts'])->toHaveKeys(['pages', 'articles', 'services', 'faqs'])
        ->and($sections)->toHaveCount(1)
        ->and($sections[$hero->id]['type'])->toBe('hero')
        ->and($sections[$hero->id]['enabled'])->toBeTrue()
        ->and($sections[$hero->id]['writableFields'])->toContain('title', 'primaryAction.label');
});

test('it lists header and footer menu items with their hidden flag', function () {
    SiteSetting::factory()->create();
    MenuItem::factory()->in(MenuLocation::Header, 'en')->create(['label' => 'Home link', 'hidden' => false]);
    MenuItem::factory()->in(MenuLocation::Header, 'en')->create(['label' => 'Draft link', 'hidden' => true]);
    MenuItem::factory()->in(MenuLocation::Footer, 'en')->create(['label' => 'Footer link', 'hidden' => false]);
    MenuItem::factory()->in(MenuLocation::Header, 'pl')->create(['label' => 'Inny język']);

    $menu = showSite(showSiteContext(User::factory()->admin()->create()))['menu'];

    expect(array_column($menu['header'], 'title'))->toBe(['Home link', 'Draft link'])
        ->and(array_column($menu['header'], 'hidden'))->toBe([false, true])
        ->and(array_column($menu['header'], 'published'))->toBe([true, false])
        ->and($menu['header'][0])->toHaveKeys(['id', 'title', 'hidden', 'published'])
        ->and(array_column($menu['footer'], 'title'))->toBe(['Footer link']);
});

test('it refuses a user who may not view the site settings', function () {
    SiteSetting::factory()->create();

    expect(showSiteRaw(showSiteContext(User::factory()->create())))->toBe(ChatToolContext::DENIED);
});

test('it never contains keys, recipients or maintenance data', function () {
    SiteSetting::factory()->create([
        'contact_recipients' => ['secret-recipient@example.test'],
        'contact_recipient_email' => 'secret-recipient@example.test',
        'maintenance' => true,
        'chat_widget_id' => 'widget-secret',
    ]);

    $raw = showSiteRaw(showSiteContext(User::factory()->admin()->create()));

    expect($raw)->not->toContain('contact_recipients')
        ->and($raw)->not->toContain('api_key')
        ->and($raw)->not->toContain('maintenance')
        ->and($raw)->not->toContain('secret-recipient')
        ->and($raw)->not->toContain('widget-secret');
});

test('it gives the agent the show_site tool', function () {
    $agent = new SiteBuilderAgent(showSiteContext(User::factory()->admin()->create()));
    $tools = collect($agent->tools());

    expect($tools->contains(fn ($tool): bool => $tool instanceof ShowSiteTool))->toBeTrue()
        ->and((string) $agent->instructions())->toContain('Call show_site first');
});

test('it shows the writable paths of a section with their current text', function () {
    SiteSetting::factory()->create();
    $features = HomeSection::factory()->create([
        'locale' => 'en',
        'type' => HomeSectionType::Features,
        'content' => HomeSectionSeeder::landingContent(HomeSectionType::Features, 'en'),
    ]);
    $hero = HomeSection::factory()->create([
        'locale' => 'en',
        'type' => HomeSectionType::Hero,
        'content' => HomeSectionSeeder::landingContent(HomeSectionType::Hero, 'en'),
    ]);

    $sections = collect(showSite(showSiteContext(User::factory()->admin()->create()))['homeSections'])->keyBy('id');
    $items = $features->content->items;

    expect($sections[$features->id]['writable'])->toHaveKey('items.0.title', $items[0]->title)
        ->and($sections[$features->id]['writable'])->toHaveKey('items.3.description', $items[3]->description)
        ->and($sections[$features->id]['writable'])->not->toHaveKey('items.0.icon')
        ->and($sections[$hero->id]['writable'])->toHaveKey('primaryAction.label', $hero->content->primaryAction->label)
        ->and($sections[$hero->id]['writable'])->not->toHaveKey('primaryAction.target')
        ->and($sections[$hero->id]['writable'])->not->toHaveKey('imageId');
});

test('the seo texts of the fallback language are not shown as the seo of the current language', function () {
    $default = app(LocalizationConfig::class)->getPublicDefault();
    $other = $default === 'en' ? 'pl' : 'en';
    $setting = SiteSetting::factory()->create();
    SiteSettingTranslation::factory()->for($setting)->create(['locale' => $default, 'seo_title' => 'Fallback title', 'seo_description' => 'Fallback description']);
    $user = User::factory()->admin()->create();

    $own = showSite(showSiteContext($user, $default));
    $foreign = showSite(showSiteContext($user, $other));

    expect($own['seoTitle'])->toBe('Fallback title')
        ->and($foreign['seoTitle'])->toBe('')
        ->and($foreign['seoDescription'])->toBe('');
});

test('it lists published pages that are missing from the header or the footer, without legal pages', function () {
    SiteSetting::factory()->create();
    $linked = Page::factory()->create();
    PageTranslation::factory()->published()->create(['page_id' => $linked->id, 'locale' => 'en', 'title' => 'Linked everywhere']);
    $footerGap = Page::factory()->create();
    PageTranslation::factory()->published()->create(['page_id' => $footerGap->id, 'locale' => 'en', 'title' => 'About us']);
    $draft = Page::factory()->create();
    PageTranslation::factory()->draft()->create(['page_id' => $draft->id, 'locale' => 'en', 'title' => 'Unpublished']);
    $otherLocale = Page::factory()->create();
    PageTranslation::factory()->published()->create(['page_id' => $otherLocale->id, 'locale' => 'pl', 'title' => 'Polska']);
    $legal = Page::factory()->create();
    PageTranslation::factory()->published()->create(['page_id' => $legal->id, 'locale' => 'en', 'title' => 'Privacy', 'slug' => LegalPages::SLUGS['privacy']['en']]);

    foreach ([MenuLocation::Header, MenuLocation::Footer] as $location) {
        MenuItem::factory()->in($location, 'en')->page($linked)->create();
    }
    MenuItem::factory()->in(MenuLocation::Header, 'en')->page($footerGap)->create();

    $unlinked = showSite(showSiteContext(User::factory()->admin()->create()))['unlinkedPages'];

    expect($unlinked['header'])->toEqual([['id' => $draft->id, 'title' => 'Unpublished', 'published' => false]])
        ->and($unlinked['footer'])->toEqual([
            ['id' => $footerGap->id, 'title' => 'About us', 'published' => true],
            ['id' => $draft->id, 'title' => 'Unpublished', 'published' => false],
        ]);
});

test('a page added to the menu by a hidden item of the change set is no longer unlinked', function () {
    SiteSetting::factory()->create();
    $page = Page::factory()->create();
    PageTranslation::factory()->published()->create(['page_id' => $page->id, 'locale' => 'en', 'title' => 'About us']);
    $context = showSiteContext(User::factory()->admin()->create());

    expect(showSite($context)['unlinkedPages']['footer'])->toHaveCount(1);

    MenuItem::factory()->in(MenuLocation::Footer, 'en')->page($page)->create(['hidden' => true]);

    expect(showSite($context)['unlinkedPages']['footer'])->toBe([])
        ->and(showSite($context)['unlinkedPages']['header'])->toHaveCount(1);
});

test('the list of unlinked pages is limited to 30 entries per menu', function () {
    SiteSetting::factory()->create();
    foreach (range(1, 32) as $i) {
        $page = Page::factory()->create();
        PageTranslation::factory()->published()->create(['page_id' => $page->id, 'locale' => 'en']);
    }

    $unlinked = showSite(showSiteContext(User::factory()->admin()->create()))['unlinkedPages'];

    expect($unlinked['header'])->toHaveCount(30)->and($unlinked['footer'])->toHaveCount(30);
});

test('it shows whether the buttons of a hero exist and the allowed targets', function () {
    $hero = HomeSection::factory()->ofType(HomeSectionType::Hero)->create(['locale' => 'en']);
    $faq = HomeSection::factory()->ofType(HomeSectionType::Faq)->create(['locale' => 'en']);

    $sections = collect(showSite(showSiteContext(User::factory()->admin()->create()))['homeSections'])->keyBy('id');

    expect($sections[$hero->id]['buttons'])->toEqual([
        'primaryAction' => false,
        'secondaryAction' => false,
        'allowedTargets' => ['contact', 'services', 'articles', 'projects'],
    ])->and($sections[$faq->id])->not->toHaveKey('buttons');
});
