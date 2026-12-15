<?php

namespace App\Actions\Search;

use App\Data\Search\PublicSearchResultData;
use App\Enums\SearchResultType;
use App\Models\Service;
use App\Models\ServiceTranslation;
use Illuminate\Database\Eloquent\Builder;

/**
 * Published services: the default language comes from the record, other
 * languages from its translations.
 */
class ServiceSearchType extends AbstractPublicSearchType
{
    public function type(): SearchResultType
    {
        return SearchResultType::Service;
    }

    /**
     * @return list<PublicSearchResultData>
     */
    public function search(string $term, string $locale, int $limit): array
    {
        $services = $this->isDefaultLocale($locale)
            ? Service::search($term)
                ->query(fn (Builder $query) => $query->where('published', true))
                ->take($limit)
                ->get()
            : ServiceTranslation::search($term)
                ->query(fn (Builder $query) => $query
                    ->where('locale', $locale)
                    ->whereHas('service', fn (Builder $service) => $service->where('published', true)))
                ->take($limit)
                ->get();

        $results = [];
        foreach ($services as $service) {
            $results[] = $this->result($service->name, 'services.show', $service->slug, $locale, $service->description);
        }

        return $results;
    }
}
