<?php

namespace App\Http\Controllers\Admin\Themes;

use App\Data\Admin\Themes\ThemeDraftPreviewData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Themes\ThemeDraftRequest;
use App\Themes\Stored\StoredTheme;
use App\Themes\Stored\ThemeDraft;
use App\Themes\Stored\ThemeDrafts;
use App\Themes\ThemeCatalogue;
use App\Themes\ThemeReadability;
use App\Themes\ThemeResolver;
use App\Themes\ThemeStylesheet;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Unsaved changes of the theme form: as styles for the sample next to the
 * form, or on the public site for this session alone. Nothing is saved, and
 * poor contrast does not stop anyone from looking.
 */
class ThemeDraftController extends Controller
{
    public function __construct(
        private readonly ThemeDrafts $drafts,
        private readonly ThemeCatalogue $catalogue,
    ) {}

    public function preview(ThemeDraftRequest $request, ThemeStylesheet $stylesheet, ThemeReadability $readability): JsonResponse
    {
        $theme = $this->theme($request->draft());

        return response()->json(new ThemeDraftPreviewData(
            css: $stylesheet->previewCss([$theme]),
            failures: $readability->failures($theme),
        ));
    }

    public function store(ThemeDraftRequest $request): Response
    {
        $draft = $request->draft();
        $this->theme($draft);

        $request->session()->forget(ThemeResolver::PREVIEW_KEY);
        $request->session()->put(ThemeResolver::DRAFT_KEY, $draft->toArray());

        // The theme is part of the server-rendered document: load it afresh.
        return Inertia::location(route('home'));
    }

    /**
     * @throws ValidationException When the theme or its base is gone (`theme`).
     */
    private function theme(ThemeDraft $draft): StoredTheme
    {
        $record = $this->drafts->record($draft);

        try {
            return $record === null ? throw new InvalidArgumentException('The theme is gone.') : $this->catalogue->make($record);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['theme' => __('admin.themes.broken')]);
        }
    }
}
