<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Actions\Settings\UpdateSiteSettings;
use App\Data\Admin\Settings\SiteSettingsEditorData;
use App\Data\Admin\Settings\SiteSettingsFormData;
use App\Data\Admin\Settings\SocialNetworkOptionData;
use App\Data\Content\ContentLocalesData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Settings\UpdateSiteSettingsRequest;
use App\Models\SiteSetting;
use App\Models\User;
use App\Repositories\Settings\SiteSettingsRepository;
use App\Services\Localization\LocalizationConfig;
use App\Themes\Stored\StoredTheme;
use App\Themes\Theme;
use App\Themes\ThemeCatalogue;
use App\Themes\ThemeResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Site settings form (administrators only). Authorization: `can`
 * middleware with SiteSettingPolicy on both routes.
 */
class SiteSettingsController extends Controller
{
    public function __construct(
        private readonly SiteSettingsRepository $settings,
        private readonly LocalizationConfig $localization,
    ) {}

    /**
     * Show the settings form; blank (with the fallback site name) until the
     * settings are saved for the first time.
     */
    public function edit(Request $request, ThemeCatalogue $catalogue, ThemeResolver $resolver): Response
    {
        $locales = $this->localization->getPublicLocales();
        $settings = $this->settings->forEditor();
        $themes = $catalogue->all();
        $preview = $resolver->preview($request);
        // A draft of a new theme is not on the list, but the notice names it.
        $named = $preview === null ? $themes : $themes + [$preview->slug() => $preview];

        return Inertia::render('admin/site-settings/edit', new SiteSettingsEditorData(
            settings: $settings === null
                ? SiteSettingsFormData::blank($this->settings->siteName(), $locales)
                : SiteSettingsFormData::fromSettings($settings, $locales),
            locales: ContentLocalesData::fromConfig($this->localization),
            socialNetworks: SocialNetworkOptionData::options(),
            themes: array_keys($themes),
            themeNames: array_map(fn (Theme $theme): string => $catalogue->name($theme), $named),
            themeDescriptions: array_map(
                fn (Theme $theme): string => __("admin.themes.{$theme->slug()}.description"),
                array_filter($themes, fn (Theme $theme): bool => ! $theme instanceof StoredTheme),
            ),
            themeEffects: array_filter(array_map(fn (Theme $theme): ?string => $theme->effect(), $themes)),
            activeTheme: $resolver->saved($settings?->theme)->slug(),
            previewTheme: $preview?->slug(),
            canUpdate: $request->user()?->can('update', SiteSetting::class) ?? false,
        ));
    }

    /**
     * Save the settings; a stale `updated_at` yields a `conflict` error.
     */
    public function update(UpdateSiteSettingsRequest $request, UpdateSiteSettings $updateSiteSettings): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $updateSiteSettings->handle($request->toInput(), $user, $request->expectedUpdatedAt());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.siteSettings.updated')]);

        return to_route('admin.site-settings.edit');
    }
}
