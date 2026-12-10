<?php

namespace App\Http\Middleware;

use App\Repositories\Settings\SiteSettingsRepository;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Marks the HTML of guests on the routes of config/edge-cache.php as
 * cacheable by Cloudflare. The decision fails closed: a request qualifies
 * only without any cookie the application reads, and its response only as
 * a 200 without a signed-in user or flash data. A qualifying request is
 * stateless: its session lives in memory and no cookie is sent back, so a
 * shared cache never stores `Set-Cookie`. Every other response is left
 * untouched (`no-cache, private`).
 *
 * Prepended to the web group, so it wraps the cookie and session
 * middleware. The session driver is switched per request, which assumes
 * one request per process (PHP-FPM, ADR-014); a long-running server such
 * as Octane would need another way to skip the session. Design: docs/superpowers/specs/2026-12-10-edge-cache-html-design.md.
 */
class EdgeCacheable
{
    /** Tag of every cached page; purged as a whole after content changes. */
    public const string CACHE_TAG = 'html';

    /** Prefix of route names of extra public locales (routes/web.php). */
    private const string LOCALIZED_PREFIX = 'localized.';

    /** Prefix of the "remember me" cookie of every guard. */
    private const string REMEMBER_PREFIX = 'remember_';

    public function __construct(private readonly SiteSettingsRepository $siteSettings) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->qualifies($request)) {
            return $next($request);
        }

        $sessionDriver = config('session.driver');
        config(['session.driver' => 'array']);

        try {
            $response = $next($request);
        } finally {
            config(['session.driver' => $sessionDriver]);
        }

        $response->headers->remove('Set-Cookie');

        if (! $this->isCacheable($request, $response)) {
            return $response;
        }

        $response->headers->set('Cache-Control', 'public, max-age=0, must-revalidate');
        $response->headers->set('Cloudflare-CDN-Cache-Control', 'max-age='.$this->ttl());
        $response->headers->set('Cache-Tag', self::CACHE_TAG);

        return $response;
    }

    /**
     * Whether the request may be answered without a session: the switch is
     * on, a guest reads an allowed route and nothing replaces public pages.
     */
    private function qualifies(Request $request): bool
    {
        if (! config('edge-cache.enabled') || config('demo.enabled')) {
            return false;
        }

        if (! $request->isMethodCacheable() || $request->headers->has('X-Inertia') || $request->headers->has('Authorization')) {
            return false;
        }

        if (! $this->isAllowedRoute($request) || $this->carriesVisitorCookie($request)) {
            return false;
        }

        return ! $this->siteSettings->isComingSoon() && ! $this->siteSettings->isMaintenance();
    }

    private function isAllowedRoute(Request $request): bool
    {
        $name = $request->route()?->getName();

        if (! is_string($name)) {
            return false;
        }

        if (str_starts_with($name, self::LOCALIZED_PREFIX)) {
            $name = substr($name, strlen(self::LOCALIZED_PREFIX));
        }

        return in_array($name, (array) config('edge-cache.routes', []), true);
    }

    /**
     * Whether the request carries a cookie the application reads: the
     * session, a "remember me" token or one that changes the rendered HTML.
     * The names are compared before cookie decryption.
     */
    private function carriesVisitorCookie(Request $request): bool
    {
        $names = [config('session.cookie'), ...(array) config('edge-cache.bypass_cookies', [])];

        foreach ($request->cookies->keys() as $cookie) {
            $cookie = (string) $cookie;

            if (in_array($cookie, $names, true) || str_starts_with($cookie, self::REMEMBER_PREFIX)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Second check on the finished response: only a 200 for a guest, with
     * no flash data and no `no-store` of its own, is the same for everyone.
     */
    private function isCacheable(Request $request, Response $response): bool
    {
        if ($response->getStatusCode() !== Response::HTTP_OK || $response->headers->hasCacheControlDirective('no-store')) {
            return false;
        }

        if ($request->user() !== null) {
            return false;
        }

        if (! $request->hasSession()) {
            return true;
        }

        return $request->session()->get('_flash.new', []) === []
            && $request->session()->get('_flash.old', []) === [];
    }

    private function ttl(): int
    {
        return max(0, (int) config('edge-cache.ttl', 600));
    }
}
