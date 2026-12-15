<?php

namespace App\Actions\Search;

use App\Data\Search\PublicSearchResultData;
use App\Enums\SearchResultType;
use App\Models\Project;
use App\Models\ProjectTranslation;
use Illuminate\Database\Eloquent\Builder;

/**
 * Published projects: the default language comes from the record, other
 * languages from its translations.
 */
class ProjectSearchType extends AbstractPublicSearchType
{
    public function type(): SearchResultType
    {
        return SearchResultType::Project;
    }

    /**
     * @return list<PublicSearchResultData>
     */
    public function search(string $term, string $locale, int $limit): array
    {
        $projects = $this->isDefaultLocale($locale)
            ? Project::search($term)
                ->query(fn (Builder $query) => $query->where('published', true))
                ->take($limit)
                ->get()
            : ProjectTranslation::search($term)
                ->query(fn (Builder $query) => $query
                    ->where('locale', $locale)
                    ->whereHas('project', fn (Builder $project) => $project->where('published', true)))
                ->take($limit)
                ->get();

        $results = [];
        foreach ($projects as $project) {
            $results[] = $this->result($project->name, 'projects.show', $project->slug, $locale, $project->problem);
        }

        return $results;
    }
}
