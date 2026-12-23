<?php

namespace App\Http\Controllers\Admin\Search;

use App\Data\Admin\Search\SearchConnectionData;
use App\Http\Controllers\Controller;
use App\Models\SearchConsoleSetting;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Seo\SearchConsoleReport;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Google search statistics for every panel user; only administrators see the
 * connection form. The report is deferred, so a slow Google never blocks the
 * screen.
 */
class SearchStatsController extends Controller
{
    public function __invoke(Request $request, SearchConsoleReport $report): Response
    {
        /** @var User $user */
        $user = $request->user();
        $setting = SearchConsoleSetting::query()->find(SearchConsoleSetting::SINGLETON_ID);
        $canManage = $user->can('update', SiteSetting::class);

        return Inertia::render('admin/search/index', [
            'connection' => new SearchConnectionData(
                connected: $setting !== null,
                siteUrl: $user->can('view', SiteSetting::class) ? $setting?->site_url : null,
                clientEmail: $canManage ? $setting?->client_email : null,
                canManage: $canManage,
                suggestedSiteUrl: 'sc-domain:'.(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'example.com'),
            ),
            'report' => $setting === null ? null : Inertia::defer(fn () => $report->build($setting)),
        ]);
    }
}
