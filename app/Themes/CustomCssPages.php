<?php

namespace App\Themes;

use App\Services\Localization\LocalizationConfig;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Where the custom CSS of a theme applies: on the site, but not on the pages
 * somebody needs to get into the panel and to look after their account. So no
 * CSS can lock anybody out.
 *
 * This is the only list. The document and the client (`syncSurface()`) both
 * take the answer from the shared `appliesCustomCss` prop. The address
 * decides, not the page component, so that an error page is treated like the
 * page it replaces.
 */
class CustomCssPages
{
    /** Addresses without the locale prefix. */
    private const array EXCLUDED = [
        'login', 'logout', 'register', 'forgot-password', 'reset-password/*', 'two-factor-challenge',
        'email/verify', 'email/verify/*', 'auth/*', 'passkeys/*', 'user/*', 'settings', 'settings/*',
    ];

    public function __construct(private readonly LocalizationConfig $localization) {}

    /** The document of a panel page does not hold the CSS at all; the way out of it is a full load. */
    public function isPanel(Request $request): bool
    {
        return $request->is('admin', 'admin/*');
    }

    public function includes(Request $request): bool
    {
        if ($this->isPanel($request)) {
            return false;
        }

        [$first, $rest] = [...explode('/', $request->decodedPath(), 2), ''];
        $path = in_array($first, $this->localization->getPublicLocales(), true) ? $rest : $request->decodedPath();

        return ! Str::is(self::EXCLUDED, $path);
    }
}
