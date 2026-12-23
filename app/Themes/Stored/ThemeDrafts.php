<?php

namespace App\Themes\Stored;

use App\Models\CustomTheme;
use App\Repositories\Themes\CustomThemeRepository;
use App\Themes\ThemeCatalogue;

/**
 * Records that are not saved: copies of a theme and stored themes with the
 * changes of a draft.
 */
class ThemeDrafts
{
    public function __construct(
        private readonly ThemeCatalogue $catalogue,
        private readonly CustomThemeRepository $themes,
    ) {}

    /**
     * A new record that looks like the source, overrides and custom CSS
     * included; null when no working theme has this slug.
     */
    public function copyOf(string $source): ?CustomTheme
    {
        $theme = $this->catalogue->find($source);

        if ($theme === null) {
            return null;
        }

        $copy = $theme instanceof StoredTheme
            ? $this->themes->findBySlug($source)?->replicate(['updated_by'])
            : new CustomTheme(['base_theme' => $theme->slug(), 'settings' => [], 'overrides' => null, 'custom_css' => null]);

        return $copy?->forceFill(['slug' => CustomTheme::DRAFT_SLUG, 'name' => $this->catalogue->name($theme)]);
    }

    /**
     * The record as the draft would save it; null when its theme or source is
     * gone. Never save the result. ThemeResolver leaves out the advanced
     * values of a draft whose author may no longer change them.
     */
    public function record(ThemeDraft $draft): ?CustomTheme
    {
        $record = match (true) {
            $draft->themeId !== null => CustomTheme::query()->find($draft->themeId),
            $draft->source !== null => $this->copyOf($draft->source),
            default => null,
        };

        return $record?->forceFill([
            'settings' => $draft->settings,
            'name' => $draft->name ?? $record->name,
            ...$draft->advanced,
        ]);
    }
}
