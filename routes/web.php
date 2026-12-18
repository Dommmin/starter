<?php

use App\Http\Controllers\Content\SharedPreviewController;
use App\Http\Controllers\Webhooks\MailerLiteWebhookController;
use App\Http\Controllers\Webhooks\SesWebhookController;
use App\Services\Localization\LocalizationConfig;
use Illuminate\Support\Facades\Route;

require __DIR__.'/health.php';
require __DIR__.'/seo.php';
require __DIR__.'/front.php';
require __DIR__.'/auth.php';
require __DIR__.'/social-login.php';

// Alias for default public locale: single 301 redirect to canonical root
$localizationConfig = app(LocalizationConfig::class);
$defaultLocale = $localizationConfig->getPublicDefault();
Route::get("/{$defaultLocale}", fn () => redirect('/', 301));
Route::get("/{$defaultLocale}/{path}", function (string $path) {
    if (str_starts_with($path, 'admin')) {
        abort(404);
    }

    return redirect("/{$path}", 301);
})->where('path', '.*');

// Extra active public locales with prefix: /{locale}
$extraLocales = array_values(array_diff($localizationConfig->getPublicLocales(), [$defaultLocale]));
if (! empty($extraLocales)) {
    Route::prefix('{locale}')
        ->whereIn('locale', $extraLocales)
        ->as('localized.')
        ->middleware(['web'])
        ->group(function () {
            require __DIR__.'/front.php';
            require __DIR__.'/auth.php';
        });
}

require __DIR__.'/settings.php';
require __DIR__.'/admin.php';

// Design-system showcase: registered in the local environment only.
if (app()->environment('local')) {
    require __DIR__.'/design-system.php';
    require __DIR__.'/dev-login.php';
}

// One-click demo sign-in: registered only on the public demo.
if (config('demo.enabled')) {
    require __DIR__.'/demo.php';
}

// Secret, expiring preview links shared with people without an account.
Route::get('/shared-preview/{token}', SharedPreviewController::class)
    ->where('token', '[A-Za-z0-9]{48}')
    ->middleware('throttle:30,1')
    ->name('content.shared-preview');

// Signed by MailerLite; the signature replaces the CSRF token.
Route::post('/webhooks/mailerlite', MailerLiteWebhookController::class)
    ->middleware(['module:newsletter', 'throttle:120,1'])
    ->name('webhooks.mailerlite');

// Signed by the AWS certificate of the topic; the signature replaces the CSRF token.
// A large send can bounce in bursts; SNS gives up after a few retries.
Route::post('/webhooks/ses', SesWebhookController::class)
    ->middleware(['module:newsletter', 'throttle:600,1'])
    ->name('webhooks.ses');

// Content catch-all routes must stay last: default locale without prefix,
// extra public locales under /{locale}.
require __DIR__.'/content.php';

if (! empty($extraLocales)) {
    Route::prefix('{locale}')
        ->whereIn('locale', $extraLocales)
        ->as('localized.')
        ->middleware(['web'])
        ->group(function () {
            require __DIR__.'/content.php';
        });
}
