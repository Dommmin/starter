<?php

namespace App\Http\Controllers\Admin\Search;

use App\Actions\Search\SearchPublicContent;
use App\Data\Admin\Search\ContentLinkSearchData;
use App\Data\Search\PublicSearchResultData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Search\SearchContentLinksRequest;
use Illuminate\Http\JsonResponse;

/**
 * Published pages, articles, projects and services to link to from the rich
 * text editor. URLs are paths without a host, so a link keeps working after a
 * domain change.
 */
class ContentLinkSearchController extends Controller
{
    private const int PER_TYPE = 5;

    public function __invoke(SearchContentLinksRequest $request, SearchPublicContent $search): JsonResponse
    {
        $results = array_map(
            fn (PublicSearchResultData $result): PublicSearchResultData => new PublicSearchResultData(
                type: $result->type,
                title: $result->title,
                url: parse_url($result->url, PHP_URL_PATH) ?: '/',
                excerpt: $result->excerpt,
            ),
            $search->handle($request->term(), $request->string('locale')->toString(), self::PER_TYPE),
        );

        return response()->json(new ContentLinkSearchData($results));
    }
}
