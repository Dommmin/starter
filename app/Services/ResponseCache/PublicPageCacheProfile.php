<?php

namespace App\Services\ResponseCache;

use App\Enums\PublicationStatus;
use App\Enums\ThemePreference;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\ArticleTranslation;
use App\Models\SiteSetting;
use App\Services\Consent\CookieConsent;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Spatie\ResponseCache\CacheProfiles\CacheProfile;
use Symfony\Component\HttpFoundation\Response;

/**
 * Which pages are served from the full-page cache: published content of the
 * public site, for guests only. Everything not listed here is never cached.
 */
class PublicPageCacheProfile implements CacheProfile
{
    /** Route names (without the locale prefix) whose HTML is the same for every guest. */
    private const array ROUTES = [
        'home',
        'articles.index',
        'articles.show',
        'services.index',
        'services.show',
        'projects.index',
        'projects.show',
        'pages.show',
    ];

    /** Any other query parameter ends up in the page data, so it bypasses the cache. */
    private const array QUERY_PARAMETERS = ['page', 'tag'];

    public function __construct(
        private readonly CookieConsent $consent,
        private readonly HandleInertiaRequests $inertia,
    ) {}

    /**
     * The package serves a stored response as soon as this returns true, so
     * every condition about the visitor has to be checked here.
     */
    public function enabled(Request $request): bool
    {
        return (bool) config('responsecache.enabled') && $this->shouldCacheRequest($request);
    }

    public function shouldCacheRequest(Request $request): bool
    {
        if (! $request->isMethod('GET') || $request->user() !== null || $this->hasMessageForVisitor($request)) {
            return false;
        }

        $route = preg_replace('/^localized\./', '', (string) $request->route()?->getName());

        if (! in_array($route, self::ROUTES, true)) {
            return false;
        }

        foreach ($request->query() as $key => $value) {
            if (! in_array($key, self::QUERY_PARAMETERS, true) || ! is_string($value) || preg_match('/^[a-z0-9-]{1,80}$/', $value) !== 1) {
                return false;
            }
        }

        return true;
    }

    public function shouldCacheResponse(Response $response): bool
    {
        return $response->getStatusCode() === 200
            && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html');
    }

    /**
     * The configured lifetime, cut short when an article or the announcement
     * is scheduled to appear or disappear sooner.
     */
    public function cacheLifetimeInSeconds(Request $request): int
    {
        $lifetime = (int) config('responsecache.cache.lifetime_in_seconds');
        $now = now();

        $changes = [
            ArticleTranslation::query()
                ->where('status', PublicationStatus::Published->value)
                ->where('published_at', '>', $now)
                ->min('published_at'),
            SiteSetting::query()->where('announcement_starts_at', '>', $now)->min('announcement_starts_at'),
            SiteSetting::query()->where('announcement_ends_at', '>', $now)->min('announcement_ends_at'),
        ];

        foreach (array_filter($changes) as $change) {
            $seconds = (int) ceil($now->diffInSeconds(CarbonImmutable::parse($change), false));
            $lifetime = min($lifetime, max(1, $seconds));
        }

        return $lifetime;
    }

    /**
     * What the server renders differently for two guests, plus the build and
     * theme so a stored page never refers to assets that are gone.
     */
    public function useCacheNameSuffix(Request $request): string
    {
        $appearance = $request->cookie('appearance');

        return implode('|', [
            (is_string($appearance) ? ThemePreference::tryFrom($appearance)?->value : null) ?? 'default',
            $this->consent->choiceKey($request),
            $request->cookie('sidebar_state') === 'false' ? 'closed' : 'open',
            (string) $this->inertia->version($request),
        ]);
    }

    /**
     * Validation errors and flash messages belong to one visitor.
     */
    private function hasMessageForVisitor(Request $request): bool
    {
        if (! $request->hasSession()) {
            return false;
        }

        $session = $request->session();

        return $session->get('_flash.old', []) !== []
            || $session->get('_flash.new', []) !== []
            || $session->has('errors')
            || $session->has('inertia.flash_data');
    }
}
