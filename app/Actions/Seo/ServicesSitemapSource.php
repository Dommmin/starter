<?php

namespace App\Actions\Seo;

use App\Contracts\Seo\SitemapSource;
use App\Models\Service;
use App\Services\Localization\LocalizationConfig;
use App\Services\Localization\LocalizedUrlGenerator;
use DateTimeInterface;

/**
 * Sitemap entries of the public services: the list and every published
 * record, at their canonical default-locale URLs (one-language content, so no
 * hreflang alternates).
 */
class ServicesSitemapSource implements SitemapSource
{
    public function __construct(
        private readonly LocalizationConfig $config,
        private readonly LocalizedUrlGenerator $urls,
    ) {}

    /**
     * @return iterable<array{loc: string, alternates: array<string, string>, lastmod: string|null}>
     */
    public function entries(): iterable
    {
        $locale = $this->config->getPublicDefault();

        yield ['loc' => $this->urls->url('services.index', [], $locale), 'alternates' => [], 'lastmod' => null];

        foreach (Service::query()->where('published', true)->orderBy('id')->lazy(500) as $service) {
            yield [
                'loc' => $this->urls->url('services.show', ['slug' => $service->slug], $locale),
                'alternates' => [],
                'lastmod' => $service->updated_at?->format(DateTimeInterface::ATOM),
            ];
        }
    }
}
