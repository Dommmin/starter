<?php

namespace App\Providers;

use App\Actions\Search\ArticleSearchType;
use App\Actions\Search\PageSearchType;
use App\Actions\Search\ProjectSearchType;
use App\Actions\Search\ServiceSearchType;
use App\Contracts\Search\PublicSearchType;
use Illuminate\Support\ServiceProvider;

/**
 * Content types of the public search, in the order of their result groups.
 * App\Actions\Search\SearchPublicContent collects them through the
 * PublicSearchType tag.
 */
class PublicSearchServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->tag([
            PageSearchType::class,
            ArticleSearchType::class,
            ProjectSearchType::class,
            ServiceSearchType::class,
        ], PublicSearchType::class);
    }
}
