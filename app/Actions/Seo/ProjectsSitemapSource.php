<?php

namespace App\Actions\Seo;

use App\Contracts\Seo\SitemapSource;
use App\Models\Project;
use App\Services\Localization\LocalizationConfig;
use App\Services\Localization\LocalizedUrlGenerator;
use DateTimeInterface;

/**
 * Sitemap entries of the public projects: the list and every published
 * record, at their canonical default-locale URLs (one-language content, so no
 * hreflang alternates).
 */
class ProjectsSitemapSource implements SitemapSource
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

        yield ['loc' => $this->urls->url('projects.index', [], $locale), 'alternates' => [], 'lastmod' => null];

        foreach (Project::query()->where('published', true)->orderBy('id')->lazy(500) as $project) {
            yield [
                'loc' => $this->urls->url('projects.show', ['slug' => $project->slug], $locale),
                'alternates' => [],
                'lastmod' => $project->updated_at?->format(DateTimeInterface::ATOM),
            ];
        }
    }
}
