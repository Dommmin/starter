<?php

namespace App\Actions\Seo;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Crawl one approved origin like a search engine sees it: robots.txt, the
 * sitemap and every same-origin link reachable from the home page. Pages
 * are read as served (the SSR HTML, redirects not followed automatically)
 * and checked for status, redirect chains, title/description and their
 * duplicates, canonical, noindex, reciprocal hreflang with x-default,
 * JSON-LD syntax, a single H1 and sitemap coverage. Other origins are never
 * requested. An `error` blocks the launch, a `warning` needs a look.
 */
class AuditSite
{
    private const int MAX_REDIRECTS = 5;

    private const int TIMEOUT_SECONDS = 10;

    private string $origin;

    /** @var list<array{severity: string, url: string, check: string, detail: string}> */
    private array $issues = [];

    /** @var array<string, true> */
    private array $sitemapUrls = [];

    /** @var array<string, list<string>> Target URL => pages linking to it. */
    private array $linkedFrom = [];

    /** @var array<string, array{title: string|null, description: string|null, canonical: string|null, noindex: bool, alternates: array<string, string>}> */
    private array $pages = [];

    /**
     * @return array{pages: int, issues: list<array{severity: string, url: string, check: string, detail: string}>}
     */
    public function handle(string $origin, int $maxPages = 200): array
    {
        $this->origin = rtrim($origin, '/');
        $this->issues = [];
        $this->sitemapUrls = [];
        $this->linkedFrom = [];
        $this->pages = [];

        $this->checkRobots();
        $this->readSitemap($this->origin.'/sitemap.xml');

        $queue = array_values(array_unique([$this->origin.'/', ...array_keys($this->sitemapUrls)]));
        $queued = array_fill_keys($queue, true);

        while ($queue !== []) {
            if (count($this->pages) >= $maxPages) {
                $this->issue('warning', $this->origin, 'page_limit', "Stopped after {$maxPages} pages; ".count($queue).' URL(s) were not checked.');

                break;
            }

            $url = array_shift($queue);

            foreach ($this->visit($url) as $link) {
                if (! isset($queued[$link])) {
                    $queued[$link] = true;
                    $queue[] = $link;
                }
            }
        }

        $this->checkDuplicates('title');
        $this->checkDuplicates('description');
        $this->checkHreflang();
        $this->checkSitemapCoverage();

        return ['pages' => count($this->pages), 'issues' => $this->issues];
    }

    private function checkRobots(): void
    {
        $url = $this->origin.'/robots.txt';
        $response = $this->fetch($url);

        if ($response === null || $response['status'] !== 200) {
            $this->issue('error', $url, 'robots_missing', 'robots.txt does not answer 200.');

            return;
        }

        if (preg_match('/^\s*sitemap:\s*\S+/mi', $response['body']) !== 1) {
            $this->issue('warning', $url, 'robots_sitemap', 'robots.txt does not point to the sitemap.');
        }
    }

    /**
     * Read the URLs of a sitemap or sitemap index (same origin only).
     */
    private function readSitemap(string $url, int $depth = 0): void
    {
        $response = $this->fetch($url);

        if ($response === null || $response['status'] !== 200) {
            $this->issue('error', $url, 'sitemap_missing', 'The sitemap does not answer 200.');

            return;
        }

        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($response['body']);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($xml === false) {
            $this->issue('error', $url, 'sitemap_invalid', 'The sitemap is not valid XML.');

            return;
        }

        $xml->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');

        foreach ($xml->xpath('//s:sitemap/s:loc') ?: [] as $child) {
            $childUrl = $this->normalize(trim((string) $child), $url);

            if ($childUrl !== null && $depth < 2) {
                $this->readSitemap($childUrl, $depth + 1);
            }
        }

        foreach ($xml->xpath('//s:url/s:loc') ?: [] as $loc) {
            $pageUrl = $this->normalize(trim((string) $loc), $url);

            if ($pageUrl === null) {
                $this->issue('error', trim((string) $loc), 'sitemap_foreign_url', 'The sitemap lists a URL of another origin.');

                continue;
            }

            $this->sitemapUrls[$pageUrl] = true;
        }
    }

    /**
     * Check one URL and return the same-origin links of its page.
     *
     * @return list<string>
     */
    private function visit(string $url): array
    {
        $hops = [$url];
        $current = $url;
        $response = null;

        for ($redirects = 0; $redirects <= self::MAX_REDIRECTS; $redirects++) {
            $response = $this->fetch($current);

            if ($response === null || $response['status'] < 300 || $response['status'] >= 400) {
                break;
            }

            $next = $response['location'] === null ? null : $this->normalize($response['location'], $current);

            if ($next === null) {
                break;
            }

            $hops[] = $current = $next;
        }

        $referrers = $this->referrers($url);

        if ($response === null) {
            $this->issue('error', $url, 'broken_url', 'The connection failed'.$referrers);

            return [];
        }

        if (count($hops) > 2) {
            $this->issue('warning', $url, 'redirect_chain', 'Redirect chain: '.implode(' → ', $hops));
        }

        if (count($hops) > 1 && isset($this->sitemapUrls[$url])) {
            $this->issue('warning', $url, 'sitemap_redirect', "The sitemap lists a redirect to {$current}.");
        }

        if ($response['status'] >= 300) {
            $this->issue('error', $url, 'broken_url', "HTTP {$response['status']}".$referrers);

            return [];
        }

        // A redirect target is checked as its own page.
        if ($current !== $url) {
            return [$current];
        }

        if (! str_contains($response['contentType'], 'html')) {
            return [];
        }

        return $this->analyze($url, $response['body']);
    }

    /**
     * @return list<string>
     */
    private function analyze(string $url, string $html): array
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML($html, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($document);

        $title = $this->text($xpath, '//head/title');
        $description = $this->attribute($xpath, '//meta[@name="description"]', 'content');
        $canonical = $this->attribute($xpath, '//link[@rel="canonical"]', 'href');
        $robots = strtolower($this->attribute($xpath, '//meta[@name="robots"]', 'content') ?? '');
        $noindex = str_contains($robots, 'noindex');

        if ($title === null) {
            $this->issue('error', $url, 'title_missing', 'The page has no <title>.');
        }

        if ($description === null) {
            $this->issue('warning', $url, 'description_missing', 'The page has no meta description.');
        }

        if ($canonical === null) {
            $this->issue('warning', $url, 'canonical_missing', 'The page has no canonical link.');
        } elseif ($this->normalize($canonical, $url) === null) {
            $this->issue('error', $url, 'canonical_foreign', "The canonical points to another origin: {$canonical}");
        }

        if ($noindex && isset($this->sitemapUrls[$url])) {
            $this->issue('error', $url, 'noindex_in_sitemap', 'A noindex page is listed in the sitemap.');
        }

        $h1Count = $xpath->query('//h1')->length ?? 0;

        if ($h1Count !== 1) {
            $this->issue('warning', $url, 'h1_count', "The server-rendered HTML has {$h1Count} <h1> elements instead of 1.");
        }

        foreach ($xpath->query('//script[@type="application/ld+json"]') ?: [] as $script) {
            if (! $script instanceof DOMElement) {
                continue;
            }

            json_decode($script->textContent);

            if (json_last_error() !== JSON_ERROR_NONE) {
                $this->issue('error', $url, 'json_ld_invalid', 'JSON-LD is not valid JSON: '.json_last_error_msg());
            }
        }

        $alternates = [];

        foreach ($xpath->query('//link[@rel="alternate"][@hreflang]') ?: [] as $link) {
            if (! $link instanceof DOMElement) {
                continue;
            }

            $hreflang = strtolower($link->getAttribute('hreflang'));
            $target = $this->normalize($link->getAttribute('href'), $url);

            if ($target === null) {
                $this->issue('error', $url, 'hreflang_foreign', "The hreflang alternate {$hreflang} points to another origin: {$link->getAttribute('href')}");

                continue;
            }

            $alternates[$hreflang] = $target;
        }

        $this->pages[$url] = [
            'title' => $title,
            'description' => $description,
            'canonical' => $canonical === null ? null : $this->normalize($canonical, $url),
            'noindex' => $noindex,
            'alternates' => $alternates,
        ];

        $links = [];

        foreach ($xpath->query('//a[@href]') ?: [] as $anchor) {
            if (! $anchor instanceof DOMElement) {
                continue;
            }

            $target = $this->normalize($anchor->getAttribute('href'), $url);

            if ($target !== null && $target !== $url) {
                $this->linkedFrom[$target][] = $url;
                $links[] = $target;
            }
        }

        return array_values(array_unique($links));
    }

    /**
     * Report every page whose title or description repeats an earlier page.
     *
     * @param  'title'|'description'  $field
     */
    private function checkDuplicates(string $field): void
    {
        $firstUrlByValue = [];

        foreach ($this->pages as $url => $page) {
            $value = $field === 'title' ? $page['title'] : $page['description'];

            if ($value === null || $page['noindex']) {
                continue;
            }

            $key = mb_strtolower(trim($value));

            if (isset($firstUrlByValue[$key])) {
                $this->issue('warning', $url, "{$field}_duplicate", "Same {$field} as {$firstUrlByValue[$key]}.");

                continue;
            }

            $firstUrlByValue[$key] = $url;
        }
    }

    /**
     * Each language alternate must link back with its own hreflang set, and
     * a page with alternates needs x-default.
     */
    private function checkHreflang(): void
    {
        foreach ($this->pages as $url => $page) {
            if ($page['alternates'] === []) {
                continue;
            }

            if (! isset($page['alternates']['x-default'])) {
                $this->issue('warning', $url, 'hreflang_x_default', 'The hreflang set has no x-default.');
            }

            foreach ($page['alternates'] as $hreflang => $target) {
                if ($hreflang === 'x-default' || $target === $url || ! isset($this->pages[$target])) {
                    continue;
                }

                $returnLinks = $this->pages[$target]['alternates'];
                unset($returnLinks['x-default']);

                if (! in_array($url, $returnLinks, true)) {
                    $this->issue('error', $url, 'hreflang_return', "{$target} ({$hreflang}) does not link back with hreflang.");
                }
            }
        }
    }

    private function checkSitemapCoverage(): void
    {
        $root = $this->origin.'/';

        foreach ($this->pages as $url => $page) {
            $indexable = ! $page['noindex'] && ($page['canonical'] === null || $page['canonical'] === $url);

            if (isset($this->sitemapUrls[$url]) && $url !== $root && ! isset($this->linkedFrom[$url])) {
                $this->issue('warning', $url, 'orphan', 'Listed in the sitemap, but no crawled page links to it.');
            }

            if ($indexable && ! isset($this->sitemapUrls[$url])) {
                $this->issue('warning', $url, 'not_in_sitemap', 'An indexable page is missing from the sitemap.');
            }
        }
    }

    /**
     * @return array{status: int, body: string, contentType: string, location: string|null}|null
     */
    private function fetch(string $url): ?array
    {
        try {
            $response = Http::withOptions(['allow_redirects' => false])
                ->withUserAgent('StarterSeoAudit/1.0')
                ->timeout(self::TIMEOUT_SECONDS)
                ->get($url);
        } catch (ConnectionException) {
            return null;
        }

        return [
            'status' => $response->status(),
            'body' => $response->body(),
            'contentType' => strtolower($response->header('Content-Type')),
            'location' => $response->header('Location') ?: null,
        ];
    }

    /**
     * Absolute same-origin URL without the fragment, or null for another
     * origin and non-HTTP links (mailto:, tel:, javascript:).
     */
    private function normalize(string $href, string $base): ?string
    {
        $href = trim($href);

        if ($href === '' || str_starts_with($href, '#') || preg_match('/^[a-z][a-z0-9+.-]*:/i', $href) === 1 && ! preg_match('/^https?:/i', $href)) {
            return null;
        }

        $href = explode('#', $href, 2)[0];

        if (str_starts_with($href, '//')) {
            $href = parse_url($this->origin, PHP_URL_SCHEME).':'.$href;
        } elseif (str_starts_with($href, '/')) {
            $href = $this->origin.$href;
        } elseif (preg_match('/^https?:/i', $href) !== 1) {
            $directory = preg_replace('#/[^/]*$#', '/', (string) parse_url($base, PHP_URL_PATH)) ?: '/';
            $href = $this->origin.$directory.$href;
        }

        $parts = parse_url($href);

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $origin = strtolower($parts['scheme']).'://'.strtolower($parts['host']).(isset($parts['port']) ? ':'.$parts['port'] : '');

        if ($origin !== strtolower($this->origin)) {
            return null;
        }

        return $this->origin.($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');
    }

    private function referrers(string $url): string
    {
        $from = array_slice(array_unique($this->linkedFrom[$url] ?? []), 0, 3);

        return $from === [] ? '' : ', linked from '.implode(', ', $from);
    }

    private function firstNode(DOMXPath $xpath, string $query): ?DOMNode
    {
        $node = ($xpath->query($query) ?: null)?->item(0);

        return $node instanceof DOMNode ? $node : null;
    }

    private function text(DOMXPath $xpath, string $query): ?string
    {
        $value = trim((string) $this->firstNode($xpath, $query)?->textContent);

        return $value === '' ? null : $value;
    }

    private function attribute(DOMXPath $xpath, string $query, string $attribute): ?string
    {
        $node = $this->firstNode($xpath, $query);
        $value = $node instanceof DOMElement ? trim($node->getAttribute($attribute)) : '';

        return $value === '' ? null : $value;
    }

    private function issue(string $severity, string $url, string $check, string $detail): void
    {
        $this->issues[] = ['severity' => $severity, 'url' => $url, 'check' => $check, 'detail' => $detail];
    }
}
