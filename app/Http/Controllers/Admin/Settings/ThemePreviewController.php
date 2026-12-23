<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Http\Controllers\Controller;
use App\Themes\ThemeCatalogue;
use App\Themes\ThemeResolver;
use App\Themes\ThemeStylesheet;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Trying a theme on the public site without publishing it. Only this
 * session sees it. Authorization: `can:update` of the site settings.
 */
class ThemePreviewController extends Controller
{
    /** Sample cards of the settings screen, as a stylesheet (CSP: no inline style). */
    public function styles(ThemeCatalogue $catalogue, ThemeStylesheet $stylesheet): Response
    {
        return response($stylesheet->previewCss($catalogue->all()), 200, ['Content-Type' => 'text/css; charset=UTF-8']);
    }

    public function store(Request $request, ThemeCatalogue $catalogue): HttpResponse
    {
        $theme = $request->validate(['theme' => ['required', 'string', Rule::in(array_keys($catalogue->all()))]])['theme'];

        $request->session()->forget(ThemeResolver::DRAFT_KEY);
        $request->session()->put(ThemeResolver::PREVIEW_KEY, $theme);

        // The theme is part of the server-rendered document: load it afresh.
        return Inertia::location(route('home'));
    }

    public function destroy(Request $request): HttpResponse
    {
        $request->session()->forget([ThemeResolver::PREVIEW_KEY, ThemeResolver::DRAFT_KEY]);

        return Inertia::location(route('admin.site-settings.edit'));
    }
}
