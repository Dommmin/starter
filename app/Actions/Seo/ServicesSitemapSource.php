<?php

namespace App\Actions\Seo;

use App\Models\Service;

/**
 * Sitemap entries of the public services: the list and every published
 * record, in every language it exists in (see CatalogSitemapSource).
 */
class ServicesSitemapSource extends CatalogSitemapSource
{
    protected function indexRoute(): string
    {
        return 'services.index';
    }

    protected function showRoute(): string
    {
        return 'services.show';
    }

    protected function records(): iterable
    {
        foreach (Service::query()->where('published', true)->with('translations')->orderBy('id')->lazy(500) as $service) {
            yield [
                'slug' => $service->noindex ? null : $service->slug,
                'updatedAt' => $service->updated_at,
                'translations' => $service->translations->where('noindex', false)->pluck('slug', 'locale')->all(),
            ];
        }
    }
}
