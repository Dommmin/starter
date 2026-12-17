<?php

use App\Http\Controllers\Auth\SocialLoginController;
use Illuminate\Support\Facades\Route;

/*
| Sign-in with a Google or GitHub account (module `social_login`, off by
| default). Registered once, without a locale prefix, so the callback address
| given to each provider stays the same in every language. A disabled module
| answers 404 (EnsureModuleEnabled).
*/
Route::middleware(['module:social_login', 'throttle:20,1'])
    ->prefix('auth')
    ->whereIn('provider', ['google', 'github'])
    ->group(function (): void {
        Route::get('/{provider}', [SocialLoginController::class, 'redirect'])->name('social.redirect');
        Route::get('/{provider}/callback', [SocialLoginController::class, 'callback'])->name('social.callback');
    });

Route::middleware(['module:social_login', 'auth', 'password.confirm'])
    ->delete('/settings/social/{provider}', [SocialLoginController::class, 'unlink'])
    ->whereIn('provider', ['google', 'github'])
    ->name('social.unlink');
