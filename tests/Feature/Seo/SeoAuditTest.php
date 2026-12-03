<?php

use App\Actions\Seo\AuditSite;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

const SEO_AUDIT_ORIGIN = 'https://client.test';

/**
 * A server-rendered page of the fixture site.
 *
 * @param  array{title?: string|null, description?: string|null, canonical?: string|null, robots?: string|null, h1?: list<string>, links?: list<string>, alternates?: array<string, string>, jsonLd?: list<string>}  $page
 */
function seoAuditPage(string $path, array $page = []): string
{
    $title = array_key_exists('title', $page) ? $page['title'] : 'Title of '.$path;
    $description = array_key_exists('description', $page) ? $page['description'] : 'Description of '.$path;
    $canonical = array_key_exists('canonical', $page) ? $page['canonical'] : SEO_AUDIT_ORIGIN.$path;

    $head = $title === null ? '' : "<title>{$title}</title>";
    $head .= $description === null ? '' : "<meta name=\"description\" content=\"{$description}\">";
    $head .= $canonical === null ? '' : "<link rel=\"canonical\" href=\"{$canonical}\">";
    $head .= isset($page['robots']) ? "<meta name=\"robots\" content=\"{$page['robots']}\">" : '';

    foreach ($page['alternates'] ?? [] as $hreflang => $href) {
        $head .= "<link rel=\"alternate\" hreflang=\"{$hreflang}\" href=\"{$href}\">";
    }

    foreach ($page['jsonLd'] ?? ['{"@context":"https://schema.org","@type":"WebPage"}'] as $jsonLd) {
        $head .= "<script type=\"application/ld+json\">{$jsonLd}</script>";
    }

    $body = implode('', array_map(fn (string $h1): string => "<h1>{$h1}</h1>", $page['h1'] ?? ['Heading of '.$path]));
    $body .= implode('', array_map(fn (string $href): string => "<a href=\"{$href}\">link</a>", $page['links'] ?? []));

    return "<!doctype html><html lang=\"en\"><head>{$head}</head><body>{$body}</body></html>";
}

/**
 * @param  list<string>  $paths
 */
function seoAuditSitemap(array $paths): string
{
    $urls = implode('', array_map(fn (string $path): string => '<url><loc>'.SEO_AUDIT_ORIGIN.$path.'</loc></url>', $paths));

    return '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.$urls.'</urlset>';
}

/**
 * Fake the fixture site; unknown URLs answer 404.
 *
 * @param  array<string, string|array{status: int, location: string}>  $pages  Path => HTML or redirect.
 * @param  list<string>  $sitemap
 */
function fakeSeoAuditSite(array $pages, array $sitemap, ?string $robots = null): void
{
    Http::preventStrayRequests();
    Http::fake(function (Request $request) use ($pages, $sitemap, $robots) {
        $path = parse_url($request->url(), PHP_URL_PATH) ?: '/';

        if ($path === '/robots.txt') {
            return Http::response($robots ?? "User-agent: *\nAllow: /\nSitemap: ".SEO_AUDIT_ORIGIN.'/sitemap.xml', 200, ['Content-Type' => 'text/plain']);
        }

        if ($path === '/sitemap.xml') {
            return Http::response(seoAuditSitemap($sitemap), 200, ['Content-Type' => 'application/xml']);
        }

        $page = $pages[$path] ?? null;

        if (is_array($page)) {
            return Http::response('', $page['status'], ['Location' => $page['location']]);
        }

        return $page === null
            ? Http::response('Not found', 404, ['Content-Type' => 'text/html'])
            : Http::response($page, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    });
}

/**
 * A two-language site where every check passes.
 *
 * @return array<string, string>
 */
function healthySeoAuditPages(): array
{
    $alternates = fn (string $en, string $pl): array => ['en' => SEO_AUDIT_ORIGIN.$en, 'pl' => SEO_AUDIT_ORIGIN.$pl, 'x-default' => SEO_AUDIT_ORIGIN.$en];

    return [
        '/' => seoAuditPage('/', ['links' => ['/services', '/pl', 'https://external.test/partner'], 'alternates' => $alternates('/', '/pl')]),
        '/pl' => seoAuditPage('/pl', ['links' => ['/', '/pl/uslugi'], 'alternates' => $alternates('/', '/pl')]),
        '/services' => seoAuditPage('/services', ['links' => ['/'], 'alternates' => $alternates('/services', '/pl/uslugi')]),
        '/pl/uslugi' => seoAuditPage('/pl/uslugi', ['links' => ['/pl'], 'alternates' => $alternates('/services', '/pl/uslugi')]),
    ];
}

/**
 * @param  array{pages: int, issues: list<array{severity: string, url: string, check: string, detail: string}>}  $report
 * @return list<string> "check url" pairs
 */
function seoAuditFindings(array $report): array
{
    return array_map(fn (array $issue): string => $issue['check'].' '.$issue['url'], $report['issues']);
}

test('a healthy site reports no issues and never leaves the origin', function () {
    fakeSeoAuditSite(healthySeoAuditPages(), ['/', '/pl', '/services', '/pl/uslugi']);

    $report = app(AuditSite::class)->handle(SEO_AUDIT_ORIGIN);

    expect($report['issues'])->toBe([])
        ->and($report['pages'])->toBe(4);

    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'external.test'));
});

test('missing and duplicated metadata, noindex and a second h1 are reported', function () {
    $pages = healthySeoAuditPages();
    $pages['/services'] = seoAuditPage('/services', ['title' => null, 'description' => 'Description of /', 'h1' => ['One', 'Two'], 'links' => ['/']]);
    $pages['/pl'] = seoAuditPage('/pl', ['robots' => 'noindex, follow', 'description' => null, 'h1' => [], 'links' => ['/', '/pl/uslugi']]);
    fakeSeoAuditSite($pages, ['/', '/pl', '/services', '/pl/uslugi']);

    $findings = seoAuditFindings(app(AuditSite::class)->handle(SEO_AUDIT_ORIGIN));

    expect($findings)->toContain(
        'title_missing '.SEO_AUDIT_ORIGIN.'/services',
        'description_duplicate '.SEO_AUDIT_ORIGIN.'/services',
        'h1_count '.SEO_AUDIT_ORIGIN.'/services',
        'noindex_in_sitemap '.SEO_AUDIT_ORIGIN.'/pl',
        'description_missing '.SEO_AUDIT_ORIGIN.'/pl',
        'h1_count '.SEO_AUDIT_ORIGIN.'/pl',
    );
});

test('broken links, redirect chains and a foreign canonical are reported', function () {
    $pages = healthySeoAuditPages();
    $pages['/'] = seoAuditPage('/', ['links' => ['/services', '/pl', '/missing', '/old'], 'alternates' => ['en' => SEO_AUDIT_ORIGIN.'/', 'pl' => SEO_AUDIT_ORIGIN.'/pl', 'x-default' => SEO_AUDIT_ORIGIN.'/']]);
    $pages['/old'] = ['status' => 301, 'location' => SEO_AUDIT_ORIGIN.'/older'];
    $pages['/older'] = ['status' => 301, 'location' => SEO_AUDIT_ORIGIN.'/services'];
    $pages['/services'] = seoAuditPage('/services', ['canonical' => 'https://other.test/services', 'links' => ['/'], 'alternates' => ['en' => SEO_AUDIT_ORIGIN.'/services', 'pl' => SEO_AUDIT_ORIGIN.'/pl/uslugi', 'x-default' => SEO_AUDIT_ORIGIN.'/services']]);
    fakeSeoAuditSite($pages, ['/', '/pl', '/services', '/pl/uslugi']);

    $report = app(AuditSite::class)->handle(SEO_AUDIT_ORIGIN);
    $findings = seoAuditFindings($report);

    expect($findings)->toContain(
        'broken_url '.SEO_AUDIT_ORIGIN.'/missing',
        'redirect_chain '.SEO_AUDIT_ORIGIN.'/old',
        'canonical_foreign '.SEO_AUDIT_ORIGIN.'/services',
    );

    $broken = collect($report['issues'])->firstWhere('check', 'broken_url');
    expect($broken['severity'])->toBe('error')
        ->and($broken['detail'])->toContain('404')
        ->and($broken['detail'])->toContain(SEO_AUDIT_ORIGIN.'/');
});

test('hreflang without a return link or x-default and invalid JSON-LD are reported', function () {
    $pages = healthySeoAuditPages();
    $pages['/services'] = seoAuditPage('/services', ['links' => ['/'], 'alternates' => ['en' => SEO_AUDIT_ORIGIN.'/services', 'pl' => SEO_AUDIT_ORIGIN.'/pl/uslugi']]);
    $pages['/pl/uslugi'] = seoAuditPage('/pl/uslugi', ['links' => ['/pl'], 'alternates' => ['pl' => SEO_AUDIT_ORIGIN.'/pl/uslugi', 'x-default' => SEO_AUDIT_ORIGIN.'/services'], 'jsonLd' => ['{"@type": "Organization",}']]);
    fakeSeoAuditSite($pages, ['/', '/pl', '/services', '/pl/uslugi']);

    $findings = seoAuditFindings(app(AuditSite::class)->handle(SEO_AUDIT_ORIGIN));

    expect($findings)->toContain(
        'hreflang_x_default '.SEO_AUDIT_ORIGIN.'/services',
        'hreflang_return '.SEO_AUDIT_ORIGIN.'/services',
        'json_ld_invalid '.SEO_AUDIT_ORIGIN.'/pl/uslugi',
    );
});

test('orphaned sitemap urls, linked urls outside the sitemap and a robots file without the sitemap are reported', function () {
    $pages = healthySeoAuditPages();
    $pages['/orphan'] = seoAuditPage('/orphan', ['links' => ['/']]);
    $pages['/services'] = seoAuditPage('/services', ['links' => ['/', '/hidden'], 'alternates' => ['en' => SEO_AUDIT_ORIGIN.'/services', 'pl' => SEO_AUDIT_ORIGIN.'/pl/uslugi', 'x-default' => SEO_AUDIT_ORIGIN.'/services']]);
    $pages['/hidden'] = seoAuditPage('/hidden', ['links' => ['/']]);
    fakeSeoAuditSite($pages, ['/', '/pl', '/services', '/pl/uslugi', '/orphan'], robots: "User-agent: *\nAllow: /");

    $findings = seoAuditFindings(app(AuditSite::class)->handle(SEO_AUDIT_ORIGIN));

    expect($findings)->toContain(
        'orphan '.SEO_AUDIT_ORIGIN.'/orphan',
        'not_in_sitemap '.SEO_AUDIT_ORIGIN.'/hidden',
        'robots_sitemap '.SEO_AUDIT_ORIGIN.'/robots.txt',
    );
});

test('the crawl stops at the page limit', function () {
    fakeSeoAuditSite(healthySeoAuditPages(), ['/', '/pl', '/services', '/pl/uslugi']);

    $report = app(AuditSite::class)->handle(SEO_AUDIT_ORIGIN, maxPages: 2);

    expect($report['pages'])->toBe(2)
        ->and(seoAuditFindings($report))->toContain('page_limit '.SEO_AUDIT_ORIGIN);
});

test('the command fails on blockers and saves the json report', function () {
    $pages = healthySeoAuditPages();
    $pages['/'] = seoAuditPage('/', ['links' => ['/services', '/pl', '/missing'], 'alternates' => ['en' => SEO_AUDIT_ORIGIN.'/', 'pl' => SEO_AUDIT_ORIGIN.'/pl', 'x-default' => SEO_AUDIT_ORIGIN.'/']]);
    fakeSeoAuditSite($pages, ['/', '/pl', '/services', '/pl/uslugi']);
    $path = storage_path('framework/testing/seo-audit.json');
    File::delete($path);

    $this->artisan('app:seo-audit', ['origin' => SEO_AUDIT_ORIGIN, '--json' => $path])
        ->expectsOutputToContain('broken_url')
        ->assertFailed();

    expect(json_decode(File::get($path), true))
        ->toHaveKeys(['origin', 'pages', 'issues'])
        ->and(json_decode(File::get($path), true)['origin'])->toBe(SEO_AUDIT_ORIGIN);

    File::delete($path);
});

test('the command passes on a healthy site and defaults to the application url', function () {
    config(['app.url' => SEO_AUDIT_ORIGIN]);
    fakeSeoAuditSite(healthySeoAuditPages(), ['/', '/pl', '/services', '/pl/uslugi']);

    $this->artisan('app:seo-audit')
        ->expectsOutputToContain('4')
        ->assertSuccessful();
});

test('the command rejects an origin that is not a plain http(s) origin', function () {
    Http::preventStrayRequests();
    Http::fake();

    $this->artisan('app:seo-audit', ['origin' => 'file:///etc/passwd'])->assertFailed();

    Http::assertNothingSent();
});

test('a hreflang alternate on another origin is reported and never requested', function () {
    $pages = healthySeoAuditPages();
    $pages['/services'] = seoAuditPage('/services', ['links' => ['/'], 'alternates' => ['en' => SEO_AUDIT_ORIGIN.'/services', 'pl' => 'https://evil.test/uslugi', 'x-default' => SEO_AUDIT_ORIGIN.'/services']]);
    fakeSeoAuditSite($pages, ['/', '/pl', '/services', '/pl/uslugi']);

    $findings = seoAuditFindings(app(AuditSite::class)->handle(SEO_AUDIT_ORIGIN));

    expect($findings)->toContain('hreflang_foreign '.SEO_AUDIT_ORIGIN.'/services');

    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'evil.test'));
});

test('a redirect to another origin is reported as broken and never followed', function () {
    $pages = healthySeoAuditPages();
    $pages['/'] = seoAuditPage('/', ['links' => ['/services', '/pl', '/leaving'], 'alternates' => ['en' => SEO_AUDIT_ORIGIN.'/', 'pl' => SEO_AUDIT_ORIGIN.'/pl', 'x-default' => SEO_AUDIT_ORIGIN.'/']]);
    $pages['/leaving'] = ['status' => 302, 'location' => 'https://evil.test/landing'];
    fakeSeoAuditSite($pages, ['/', '/pl', '/services', '/pl/uslugi']);

    $findings = seoAuditFindings(app(AuditSite::class)->handle(SEO_AUDIT_ORIGIN));

    expect($findings)->toContain('broken_url '.SEO_AUDIT_ORIGIN.'/leaving');

    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'evil.test'));
});
