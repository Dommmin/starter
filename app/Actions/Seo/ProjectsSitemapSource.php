<?php

namespace App\Actions\Seo;

use App\Models\Project;

/**
 * Sitemap entries of the public projects: the list and every published
 * record, in every language it exists in (see CatalogSitemapSource).
 */
class ProjectsSitemapSource extends CatalogSitemapSource
{
    protected function indexRoute(): string
    {
        return 'projects.index';
    }

    protected function showRoute(): string
    {
        return 'projects.show';
    }

    protected function records(): iterable
    {
        foreach (Project::query()->where('published', true)->with('translations')->orderBy('id')->lazy(500) as $project) {
            yield [
                'slug' => $project->noindex ? null : $project->slug,
                'updatedAt' => $project->updated_at,
                'translations' => $project->translations->where('noindex', false)->pluck('slug', 'locale')->all(),
            ];
        }
    }
}
