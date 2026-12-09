<?php

namespace App\Http\Controllers\Seo;

use App\Http\Controllers\Controller;
use App\Repositories\Settings\SiteSettingsRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

class WebManifestController extends Controller
{
    /**
     * Web app manifest that makes the site installable ("add to home
     * screen"). No service worker is registered, so nothing is cached or
     * available offline. The name comes from the site settings and the icons
     * from the app icon chosen in the panel; without one the default touch
     * icon is listed.
     */
    public function __invoke(SiteSettingsRepository $siteSettings): JsonResponse
    {
        $name = $siteSettings->siteName();
        $icons = $siteSettings->appIcons();

        return response()->json([
            'id' => '/',
            'name' => $name,
            'short_name' => Str::limit($name, 12, ''),
            'lang' => str_replace('_', '-', app()->getLocale()),
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'icons' => $icons !== [] ? $icons : [
                ['src' => url('/apple-touch-icon.png'), 'sizes' => '166x166', 'type' => 'image/png'],
            ],
        ], 200, [
            'Content-Type' => 'application/manifest+json',
            'Cache-Control' => 'public, max-age='.(int) config('seo.cache_max_age'),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
