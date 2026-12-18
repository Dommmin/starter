<?php

use App\Actions\Redirects\RecordNotFoundHit;
use App\Data\Errors\ErrorPageData;
use App\Http\Middleware\BlockChangesInDemo;
use App\Http\Middleware\EdgeCacheable;
use App\Http\Middleware\EnsureModuleEnabled;
use App\Http\Middleware\FlushPageCacheAfterChanges;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\PreventIndexingOfPrivateAreas;
use App\Http\Middleware\RedirectManagedPaths;
use App\Http\Middleware\RequirePasswordConfirmation;
use App\Http\Middleware\ResolveLocalization;
use App\Http\Middleware\SetContentSecurityPolicy;
use App\Http\Middleware\ShowComingSoonPage;
use App\Http\Middleware\ShowMaintenancePage;
use App\Services\Consent\CookieConsent;
use App\Services\Localization\LocalizationManager;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Sentry\Laravel\Integration;
use Spatie\ResponseCache\Middlewares\CacheResponse;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Reject spoofed Host headers outside local/testing so canonical,
        // hreflang and sitemap URLs always use the configured APP_URL host.
        $middleware->trustHosts();

        // Calls with their own proof instead of a session token: the signed
        // MailerLite webhook and the signed one-click unsubscribe of mails.
        $middleware->preventRequestForgery(except: [
            'webhooks/mailerlite',
            'webhooks/ses',
            'newsletter-subscriptions/*/unsubscribe',
            '*/newsletter-subscriptions/*/unsubscribe',
        ]);

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state', CookieConsent::COOKIE]);

        // Rich text documents keep the spaces at the edges of text nodes:
        // "Visit " next to a link or bold word must not lose its space.
        $middleware->trimStrings(except: ['body.*', 'translations.*.body.*']);

        // Global and before routing: former-site addresses match no route.
        // Appended after the framework stack, so trusted hosts and proxies
        // are resolved before a relative target becomes an absolute URL.
        $middleware->append(RedirectManagedPaths::class);

        // Global, so error pages rendered outside the web group (404, 403)
        // carry the policy and the nonce used by their root template.
        $middleware->append(SetContentSecurityPolicy::class);

        // First in the group, so it wraps the cookie and session middleware:
        // a guest page marked for the edge cache is answered without them
        // (config/edge-cache.php, off by default).
        $middleware->web(prepend: [
            EdgeCacheable::class,
        ]);

        $middleware->web(append: [
            HandleAppearance::class,
            ResolveLocalization::class,
            PreventIndexingOfPrivateAreas::class,
            HandleInertiaRequests::class,
            BlockChangesInDemo::class,
            ShowMaintenancePage::class,
            ShowComingSoonPage::class,
            // After the maintenance and coming soon pages, so neither is
            // stored and a stored page never hides them.
            FlushPageCacheAfterChanges::class,
            CacheResponse::class,
            // The HTML still carries every modulepreload tag; the header is
            // capped so a split bundle cannot overflow proxy/FastCGI header buffers.
            AddLinkHeadersForPreloadedAssets::using(20),
        ]);

        $middleware->alias([
            'password.confirm' => RequirePasswordConfirmation::class,
            'module' => EnsureModuleEnabled::class,
            'abilities' => CheckAbilities::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // The AI API key and the Google service account key are never flashed back to the session.
        $exceptions->dontFlash(['api_key', 'service_account']);

        // Reports unhandled exceptions to Sentry; inert while no DSN is set.
        Integration::handles($exceptions);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        /*
         * HTTP errors of HTML requests render the Inertia `errors/show` page
         * (SSR, shared data, noindex). With APP_DEBUG the 500 keeps Laravel's
         * debug page. Unmatched routes never ran ResolveLocalization, so the
         * locale is resolved here from the URL before shared data is (re)built.
         */
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request): Response {
            $status = $response->getStatusCode();

            if ($status === 404 && ! $request->is('api/*') && ! $request->expectsJson()) {
                defer(fn () => app(RecordNotFoundHit::class)->handle($request));
            }

            if (
                ! in_array($status, [403, 404, 419, 429, 500, 503], true)
                || ($status === 500 && config('app.debug'))
                || $request->is('api/*')
                || $request->expectsJson()
            ) {
                return $response;
            }

            $localization = app(LocalizationManager::class);
            if (! $request->attributes->has('localization.locale')) {
                $area = $localization->determineArea($request);
                $locale = $localization->resolveLocale($request, $area);
                $localization->setContext($area, $locale, $request);
                app()->setLocale($locale);
            }

            try {
                $inertiaMiddleware = app(HandleInertiaRequests::class);
                Inertia::version(fn () => $inertiaMiddleware->version($request));
                Inertia::share($inertiaMiddleware->share($request));

                $errorResponse = Inertia::render('errors/show', new ErrorPageData(status: $status))
                    ->toResponse($request)
                    ->setStatusCode($status);
                $errorResponse->headers->set('X-Robots-Tag', 'noindex, nofollow');

                // The page is a new response: keep the headers clients and
                // proxies act on (rate limits, maintenance retry time).
                foreach (['Retry-After', 'X-RateLimit-Limit', 'X-RateLimit-Remaining'] as $header) {
                    if ($response->headers->has($header)) {
                        $errorResponse->headers->set($header, $response->headers->all($header));
                    }
                }

                return $errorResponse;
            } catch (Throwable $renderException) {
                report($renderException);

                return $response;
            }
        });
    })->create();
