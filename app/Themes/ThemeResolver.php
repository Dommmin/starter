<?php

namespace App\Themes;

use App\Models\CustomTheme;
use App\Models\SiteSetting;
use App\Themes\Stored\ThemeDraft;
use App\Themes\Stored\ThemeDrafts;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * The theme of a request: the draft or the preview of an administrator's
 * session, else the one saved in the panel, else `APP_THEME` (a theme of the
 * code), else studio.
 */
class ThemeResolver
{
    /** Slug of a finished theme that is being tried. */
    public const string PREVIEW_KEY = 'theme_preview';

    /** Unsaved changes of the theme form ({@see ThemeDraft}). At most one of the two is set. */
    public const string DRAFT_KEY = 'theme_draft';

    public function __construct(
        private readonly ThemeCatalogue $catalogue,
        private readonly ThemeRegistry $registry,
        private readonly ThemeDrafts $drafts,
    ) {}

    public function preview(Request $request): ?Theme
    {
        if (! $request->hasSession()) {
            return null;
        }

        if ($request->session()->has(self::DRAFT_KEY)) {
            return $this->draftedTheme($request, $this->storedDraft($request));
        }

        $theme = $this->catalogue->find($request->session()->get(self::PREVIEW_KEY));

        // Checked on every request, so a revoked role ends the preview.
        return $theme !== null && $request->user()?->can('update', SiteSetting::class) ? $theme : null;
    }

    /** The draft of this session, as long as its author may still see and save it. */
    public function draft(Request $request): ?ThemeDraft
    {
        $draft = $this->storedDraft($request);

        return $this->draftedTheme($request, $draft) === null ? null : $draft;
    }

    public function saved(?string $stored): Theme
    {
        return $this->catalogue->find($stored)
            ?? $this->registry->find((string) config('app.theme'))
            ?? $this->registry->default();
    }

    /**
     * Overrides and custom CSS of the draft count only while its author may
     * change them; without that right the stored ones do.
     */
    private function storedDraft(Request $request): ?ThemeDraft
    {
        $draft = $request->hasSession() ? ThemeDraft::fromArray($request->session()->get(self::DRAFT_KEY)) : null;

        return $draft === null || $draft->advanced === [] || $request->user()?->can('advanced', CustomTheme::class)
            ? $draft
            : $draft->withoutAdvanced();
    }

    /**
     * Built again on every request: the right to change themes may be gone, and
     * so may the theme, its base or a setting the draft uses.
     */
    private function draftedTheme(Request $request, ?ThemeDraft $draft): ?Theme
    {
        $user = $request->user();

        if ($user === null || $draft === null) {
            return null;
        }

        $record = $this->drafts->record($draft);

        if ($record === null || ! $user->can('update', $record)) {
            return null;
        }

        try {
            return $this->catalogue->make($record);
        } catch (InvalidArgumentException) {
            return null;
        }
    }
}
