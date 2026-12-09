<?php

use App\Http\Controllers\Seo\FeedController;
use App\Http\Controllers\Seo\LlmsTxtController;
use App\Http\Controllers\Seo\RobotsController;
use App\Http\Controllers\Seo\SitemapController;
use App\Http\Controllers\Seo\WebManifestController;
use App\Services\Localization\LocalizationConfig;
use Illuminate\Support\Facades\Route;

/*
| Crawler endpoints outside locale prefixes. They are stateless and publicly
| cacheable, so the session/cookie/CSRF middleware of the web group is
| skipped (no Set-Cookie on a `Cache-Control: public` response).
*/
Route::get('/sitemap.xml', SitemapController::class)
    ->withoutMiddleware('web')
    ->name('sitemap');

Route::get('/robots.txt', RobotsController::class)
    ->withoutMiddleware('web')
    ->name('robots');

Route::get('/llms.txt', LlmsTxtController::class)
    ->withoutMiddleware('web')
    ->name('llms');

/*
| RSS feed of the articles: the default locale at `/feed.xml`, every other
| public locale under its prefix. Stateless like the sitemap.
*/
Route::get('/feed.xml', FeedController::class)
    ->withoutMiddleware('web')
    ->name('feed');

$feedLocalization = app(LocalizationConfig::class);
$feedLocales = array_values(array_diff($feedLocalization->getPublicLocales(), [$feedLocalization->getPublicDefault()]));

if ($feedLocales !== []) {
    Route::get('/{locale}/feed.xml', FeedController::class)
        ->whereIn('locale', $feedLocales)
        ->withoutMiddleware('web')
        ->name('localized.feed');
}
Route::get('/manifest.webmanifest', WebManifestController::class)
    ->withoutMiddleware('web')
    ->name('manifest');
