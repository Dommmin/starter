<?php

namespace App\Http\Controllers\Seo;

use App\Actions\Seo\BuildFeed;
use App\Http\Controllers\Controller;
use App\Services\Localization\LocalizationConfig;
use Illuminate\Http\Response;

class FeedController extends Controller
{
    public function __invoke(BuildFeed $buildFeed, LocalizationConfig $config, ?string $locale = null): Response
    {
        return response($buildFeed->handle($locale ?? $config->getPublicDefault()), 200, [
            'Content-Type' => 'application/rss+xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age='.(int) config('seo.cache_max_age'),
        ]);
    }
}
