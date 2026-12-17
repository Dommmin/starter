<?php

use App\Http\Controllers\Api\ArticleController;
use App\Http\Controllers\Api\ContentListController;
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
        Route::middleware('abilities:articles:write')->group(function (): void {
            Route::get('/articles', [ContentListController::class, 'articles'])->name('articles.index');
            Route::get('/tags', [ContentListController::class, 'tags'])->name('tags.index');
            Route::get('/series', [ContentListController::class, 'series'])->name('series.index');
        });

        Route::post('/articles', [ArticleController::class, 'store'])
            ->middleware(['abilities:articles:write', FlushPageCacheAfterChanges::class])
            ->name('articles.store');
    });
