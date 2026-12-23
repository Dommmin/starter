<?php

namespace App\Themes;

use App\Models\SiteSetting;
use Illuminate\Http\Request;

/**
 * The theme of a request: the preview of an administrator's session, else the
 * one saved in the panel, else `APP_THEME` (a theme of the code), else studio.
 */
class ThemeResolver
{
    public const string PREVIEW_KEY = 'theme_preview';

    public function __construct(
        private readonly ThemeCatalogue $catalogue,
        private readonly ThemeRegistry $registry,
    ) {}

    public function preview(Request $request): ?Theme
    {
        if (! $request->hasSession()) {
            return null;
        }

        $theme = $this->catalogue->find($request->session()->get(self::PREVIEW_KEY));

        // Checked on every request, so a revoked role ends the preview.
        return $theme !== null && $request->user()?->can('update', SiteSetting::class) ? $theme : null;
    }

    public function saved(?string $stored): Theme
    {
        return $this->catalogue->find($stored)
            ?? $this->registry->find((string) config('app.theme'))
            ?? $this->registry->default();
    }
}
