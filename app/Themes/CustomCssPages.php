<?php

namespace App\Themes;

use App\Services\Localization\LocalizationManager;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Where the custom CSS of a theme applies: on the site, but not on the pages
 * somebody needs to get into the panel and to look after their account. So no
 * CSS can lock anybody out.
 *
 * The sign-in pages come from LocalizationManager::isAuthPath(); this class
 * adds the account pages. The document and the client (`syncSurface()`) both
 * take the answer from the shared `appliesCustomCss` prop. The address
 * decides, not the page component, so that an error page is treated like the
 * page it replaces.
 */
class CustomCssPages
{
    /** Panel addresses that show a screen of the site. */
    private const array SITE_SCREENS = ['admin.pages.preview', 'admin.articles.preview'];

    /** Added to the sign-in pages; none of these has a locale prefix. */
    private const array ACCOUNT = ['auth/*', 'passkeys/*', 'user/*', 'settings', 'settings/*'];

    public function __construct(private readonly LocalizationManager $localization) {}

    /** The document of a panel page does not hold the CSS at all; the way out of it is a full load. */
    public function isPanel(Request $request): bool
    {
        return $request->is('admin', 'admin/*') && ! $request->routeIs(...self::SITE_SCREENS);
    }

    public function includes(Request $request): bool
    {
        return ! $this->isPanel($request)
            && ! $this->localization->isAuthPath($request)
            && ! Str::is(self::ACCOUNT, $request->decodedPath());
    }
}
