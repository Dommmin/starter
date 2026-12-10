<?php

namespace App\Http\Middleware;

use App\Repositories\Settings\SiteSettingsRepository;
use App\Services\Booking\BookingProvider;
use App\Services\Turnstile\TurnstileVerifier;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends the Content Security Policy from config/csp.php on every response.
 * The per-request nonce generated for Vite covers the inline scripts and
 * styles of the root template, so the policy never needs 'unsafe-inline'.
 * In Report-Only mode (default) violations are measured, not enforced.
 */
class SetContentSecurityPolicy
{
    public function __construct(private readonly SiteSettingsRepository $settings) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        // A response with its own (stricter) policy, such as a media download, keeps it.
        if ($response->headers->has('Content-Security-Policy')) {
            return $response;
        }

        $header = config('csp.report_only')
            ? 'Content-Security-Policy-Report-Only'
            : 'Content-Security-Policy';

        $response->headers->set($header, $this->policy($nonce));

        return $response;
    }

    protected function policy(string $nonce): string
    {
        $dev = $this->devServerOrigins();
        $analytics = $this->plausibleOrigins();
        $turnstile = app(TurnstileVerifier::class)->isEnabled() ? [TurnstileVerifier::ORIGIN] : [];
        $beacons = $this->marketingBeaconOrigins();

        $directives = [
            'default-src' => ["'self'"],
            'script-src' => ["'self'", "'nonce-{$nonce}'", ...$this->configuredOrigins('csp.script_src'), ...$analytics, ...$turnstile, ...$dev['http']],
            'style-src' => ["'self'", "'nonce-{$nonce}'", ...$dev['http']],
            'img-src' => ["'self'", 'data:', 'blob:', ...$beacons['img'], ...$dev['http']],
            'font-src' => ["'self'", ...$dev['http']],
            'connect-src' => ["'self'", ...$this->configuredOrigins('csp.connect_src'), ...$analytics, ...$beacons['connect'], ...$turnstile, ...$dev['http'], ...$dev['ws']],
            // The push service worker (public/sw.js).
            'worker-src' => ["'self'"],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
            'frame-ancestors' => ["'none'"],
            'form-action' => ["'self'"],
        ];

        // Frames load only after a click: the video and map embeds (privacy-enhanced
        // YouTube and Vimeo hosts, OpenStreetMap) and, when configured, the booking
        // calendar; the Turnstile challenge frame only while it is on.
        $booking = BookingProvider::origin();
        $directives['frame-src'] = [
            "'self'",
            'https://www.youtube-nocookie.com',
            'https://player.vimeo.com',
            'https://www.openstreetmap.org',
            ...($booking !== null ? [$booking] : []),
            ...$turnstile,
        ];

        $reportUri = config('csp.report_uri');
        if (is_string($reportUri) && $reportUri !== '') {
            $directives['report-uri'] = [$reportUri];
        }

        return collect($directives)
            ->map(fn (array $sources, string $name): string => $name.' '.implode(' ', array_unique($sources)))
            ->implode('; ');
    }

    /**
     * @return list<string>
     */
    protected function configuredOrigins(string $key): array
    {
        $value = config($key);

        return is_string($value) ? array_values(array_filter(explode(' ', $value))) : [];
    }

    /**
     * Origin of the configured Plausible script (services.plausible), which
     * also receives its events; the script loads only after the analytics
     * consent, but the policy allows it whenever it is configured. The
     * domain may come from the panel; the origin always comes from the
     * environment script URL.
     *
     * @return list<string>
     */
    protected function plausibleOrigins(): array
    {
        $origins = [];
        $scriptUrl = $this->settings->plausible()?->scriptUrl;

        if ($scriptUrl !== null) {
            $host = parse_url($scriptUrl, PHP_URL_HOST);
            $port = parse_url($scriptUrl, PHP_URL_PORT);

            if (is_string($host) && $host !== '') {
                $origins[] = 'https://'.$host.(is_int($port) ? ':'.$port : '');
            }
        }

        $integrations = $this->settings->marketingIntegrations();
        if ($integrations !== null) {
            if ($integrations->ga4Id !== null || $integrations->gtmId !== null) {
                $origins[] = 'https://www.googletagmanager.com';
                $origins[] = 'https://www.google-analytics.com';
            }
            if ($integrations->metaPixelId !== null) {
                $origins[] = 'https://connect.facebook.net';
                $origins[] = 'https://www.facebook.com';
            }
            if ($integrations->chatProvider === 'crisp' && $integrations->chatWidgetId !== null) {
                $origins[] = 'https://client.crisp.chat';
            }
            if ($integrations->chatProvider === 'tawk' && $integrations->chatWidgetId !== null) {
                $origins[] = 'https://embed.tawk.to';
            }
        }

        return array_values(array_unique($origins));
    }

    /**
     * Hosts that receive measurement requests from the configured Google tags
     * and Meta Pixel. The Google list follows the "Google Analytics without
     * Ads features" section of Google's CSP guide
     * (developers.google.com/tag-platform/security/guides/csp); advertising
     * hosts are deliberately left out.
     *
     * @return array{img: list<string>, connect: list<string>}
     */
    protected function marketingBeaconOrigins(): array
    {
        $integrations = $this->settings->marketingIntegrations();
        $img = [];
        $connect = [];

        if ($integrations?->ga4Id !== null || $integrations?->gtmId !== null) {
            $img = ['https://www.googletagmanager.com', 'https://*.google-analytics.com'];
            $connect = ['https://*.google-analytics.com', 'https://*.google.com'];
        }

        if ($integrations?->metaPixelId !== null) {
            $img[] = 'https://www.facebook.com';
        }

        return ['img' => $img, 'connect' => $connect];
    }

    /**
     * The Vite dev server (assets, React Refresh, HMR websocket) is a separate
     * origin only while public/hot exists, i.e. in local development.
     *
     * @return array{http: list<string>, ws: list<string>}
     */
    protected function devServerOrigins(): array
    {
        if (! Vite::isRunningHot()) {
            return ['http' => [], 'ws' => []];
        }

        $origin = rtrim(trim((string) file_get_contents(Vite::hotFile())), '/');

        if (! str_starts_with($origin, 'http')) {
            return ['http' => [], 'ws' => []];
        }

        return ['http' => [$origin], 'ws' => ['ws'.substr($origin, 4)]];
    }
}
