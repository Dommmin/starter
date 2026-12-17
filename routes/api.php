<?php

use App\Http\Controllers\Api\ArticleController;
use App\Http\Middleware\BlockChangesInDemo;
use App\Http\Middleware\FlushPageCacheAfterChanges;
use Illuminate\Support\Facades\Route;

/*
| Token API for writing articles from outside the panel, described in
| docs/api/content-api.openapi.yaml. Module `article_api`, off by default.
*/
Route::prefix('v1')
    ->name('api.')
    ->middleware(['module:article_api', 'throttle:content-api', 'auth:sanctum', BlockChangesInDemo::class])
    ->group(function (): void {
        Route::post('/articles', [ArticleController::class, 'store'])
            ->middleware(['abilities:articles:write', FlushPageCacheAfterChanges::class])
            ->name('articles.store');
    });
