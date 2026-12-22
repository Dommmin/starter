<?php

namespace App\Actions\Admin;

use App\Contracts\Search\AdminSearchSource;
use App\Data\Admin\Search\AdminSearchResultData;
use App\Models\User;

/**
 * Search every registered AdminSearchSource the user may list (`viewAny`
 * on the source model) for the command palette. A record the user may list
 * but not open comes back without its address.
 */
class SearchAdminRecords
{
    /** Results per source; the palette shows each type as one group. */
    public const int LIMIT_PER_SOURCE = 5;

    /**
     * @param  iterable<AdminSearchSource>  $sources
     */
    public function __construct(private readonly iterable $sources) {}

    /**
     * @return list<AdminSearchResultData>
     */
    public function handle(User $user, string $term): array
    {
        $results = [];

        foreach ($this->sources as $source) {
            if ($user->can('viewAny', $source->model())) {
                array_push($results, ...$this->linked($source, $user, $source->search($term, self::LIMIT_PER_SOURCE)));
            }
        }

        return $results;
    }

    /**
     * The results without the address of the records the user may not open.
     *
     * @param  list<AdminSearchResultData>  $results
     * @return list<AdminSearchResultData>
     */
    private function linked(AdminSearchSource $source, User $user, array $results): array
    {
        if ($results === []) {
            return [];
        }

        $records = $source->model()::query()->findMany(array_column($results, 'id'));

        foreach ($results as $result) {
            $record = $records->find($result->id);

            if ($record === null || ! $user->can($source->openAbility(), $record)) {
                $result->url = null;
            }
        }

        return $results;
    }
}
