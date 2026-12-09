<?php

namespace App\Http\Controllers\Search;

use App\Actions\Search\SearchPublicContent;
use App\Data\Search\PublicSearchPageData;
use App\Data\Search\PublicSearchSuggestionsData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Search\SearchPublicContentRequest;
use App\Services\Localization\LocalizationManager;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public search: a full results page (also without JavaScript) and the JSON
 * suggestions shown while typing.
 */
class PublicSearchController extends Controller
{
    private const int PAGE_PER_TYPE = 10;

    private const int SUGGESTIONS_PER_TYPE = 3;

    public function __construct(
        private readonly SearchPublicContent $search,
        private readonly LocalizationManager $localization,
    ) {}

    public function index(SearchPublicContentRequest $request): Response
    {
        $locale = $this->localization->getCurrentLocale($request);
        $term = $request->term();
        $searchable = SearchPublicContent::isSearchable($term);

        return Inertia::render('public/search', new PublicSearchPageData(
            query: $term,
            results: $searchable ? $this->search->handle($term, $locale, self::PAGE_PER_TYPE) : [],
            tooShort: $term !== '' && ! $searchable,
            locale: $locale,
        ));
    }

    public function suggestions(SearchPublicContentRequest $request): JsonResponse
    {
        $locale = $this->localization->getCurrentLocale($request);
        $term = $request->term();

        return response()->json(new PublicSearchSuggestionsData(
            query: $term,
            results: $this->search->handle($term, $locale, self::SUGGESTIONS_PER_TYPE),
        ));
    }
}
