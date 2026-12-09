<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Actions\Settings\UpdateSearchConsoleSettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Settings\UpdateSearchConsoleSettingsRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Search Console connection (administrators only, `can` middleware with
 * SiteSettingPolicy and a recent password confirmation).
 */
class SearchConsoleSettingsController extends Controller
{
    public function update(UpdateSearchConsoleSettingsRequest $request, UpdateSearchConsoleSettings $settings): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $settings->update($request->siteUrl(), $request->key(), $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.searchStats.saved')]);

        return to_route('admin.search-stats.index');
    }

    public function destroy(Request $request, UpdateSearchConsoleSettings $settings): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $settings->clear($user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.searchStats.removed')]);

        return to_route('admin.search-stats.index');
    }
}
