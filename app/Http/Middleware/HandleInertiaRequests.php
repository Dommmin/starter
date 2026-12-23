<?php

namespace App\Http\Middleware;

use App\Actions\Seo\BuildFeed;
use App\Data\Admin\Menu\AdminMenuGroupData;
use App\Data\Admin\Menu\AdminMenuItemData;
use App\Data\Consent\ConsentData;
use App\Data\Contact\ContactFormData;
use App\Data\Navigation\NavigationData;
use App\Data\Seo\SeoDefaultsData;
use App\Data\Seo\SeoOrganizationData;
use App\Enums\Module;
use App\Enums\Permission;
use App\Models\Article;
use App\Models\Page;
use App\Models\SiteSetting;
use App\Models\User;
use App\Repositories\Contact\ContactFormRepository;
use App\Repositories\Settings\SiteSettingsRepository;
use App\Services\Consent\CookieConsent;
use App\Services\Localization\LocalizationManager;
use App\Services\Localization\LocalizedUrlGenerator;
use App\Services\Navigation\PublicNavigation;
use App\Services\Newsletter\NewsletterSignup;
use App\Services\Turnstile\TurnstileVerifier;
use App\Support\AdminMenu\BuildAdminMenu;
use App\Themes\CustomCssPages;
use App\Themes\ThemeResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Middleware;
use Inertia\OptionalProp;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Public routes whose parameters differ per locale (translated slugs).
     *
     * @var list<string>
     */
    private const TRANSLATED_PARAMETER_ROUTES = ['pages.show', 'articles.show', 'services.show', 'projects.show'];

    public function __construct(
        private readonly ContactFormRepository $contactForms,
        protected LocalizationManager $localization,
        protected LocalizedUrlGenerator $urlGenerator,
        protected SiteSettingsRepository $siteSettings,
        protected PublicNavigation $navigation,
        protected CookieConsent $consent,
        protected BuildFeed $feed,
        protected TurnstileVerifier $turnstile,
        protected BuildAdminMenu $adminMenu,
        protected ThemeResolver $themes,
        protected CustomCssPages $customCssPages,
    ) {}

    /**
     * Composition and effect of the active theme; colours and decoration
     * come with the document itself. `editUrl` leads the author of a draft back
     * to its form.
     *
     * @return array{direction: string, theme: array{slug: string, effect: string|null, preview: bool, editUrl: string|null}}
     */
    private function themeProps(Request $request): array
    {
        $appearance = $this->siteSettings->appearance();
        $draft = $appearance->isThemePreview ? $this->themes->draft($request) : null;

        return [
            'direction' => $appearance->direction->value,
            'theme' => [
                'slug' => $appearance->theme,
                'effect' => $appearance->themeEffect,
                'preview' => $appearance->isThemePreview,
                'editUrl' => match (true) {
                    $draft === null => null,
                    $draft->themeId !== null => route('admin.themes.edit', $draft->themeId),
                    default => route('admin.themes.create', ['source' => $draft->source]),
                },
            ],
        ];
    }

    /**
     * Determines the current asset version.
     *
     * The site and the account pages wear the theme of the document, so any
     * change of it has to load them again. The panel does not: there a reload
     * would only drop what a form holds after a refused save. The two versions
     * differ, so the way between the panel and the site is always a full load.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        $assets = parent::version($request);

        return $this->customCssPages->isPanel($request)
            ? $assets
            : $assets.'-'.$this->siteSettings->appearance()->themeVersion;
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $i18n = $this->localization->getPayload($request);
        if ($i18n['area'] === 'public') {
            $theme = $this->siteSettings->appearance()->baseTheme;
            $copy = trans("storefront/{$theme}", [], $i18n['locale']);
            if (is_array($copy)) {
                $i18n['messages'] = array_replace_recursive($i18n['messages'], $copy);
            }
            $i18n['alternateUrls'] = $this->alternateUrls($request);
        }

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
                'registerUrl' => Route::has('register') ? $this->urlGenerator->url('register') : null,
                'can' => [
                    'accessAdminPanel' => $request->user()?->hasPermission(Permission::PanelAccess) ?? false,
                    'manageSiteSettings' => $request->user()?->can('update', SiteSetting::class) ?? false,
                    'useAssistantChat' => $request->user()?->can('use-assistant-chat') ?? false,
                    'manageApiTokens' => Module::ArticleApi->isEnabled() && ($request->user()?->can('create', Article::class) ?? false),
                ],
            ],
            'locale' => app()->getLocale(),
            'i18n' => $i18n,
            'seo' => $this->seoDefaults($request),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'site' => fn () => $this->siteSettings->current(),
            ...$this->themeProps($request),
            'appliesCustomCss' => $this->customCssPages->includes($request),
            ...$this->publicNavigation($i18n['area'], $i18n['locale']),
            ...$this->contactModal($i18n['area'], $i18n['locale']),
            ...$this->cookieConsent($request, $i18n['area'], $i18n['locale']),
            ...$this->panelMenu($request, $i18n['area']),
            ...($i18n['area'] === 'public' && NewsletterSignup::isOffered() ? ['newsletter' => true] : []),
            ...($i18n['area'] === 'public' && $this->turnstile->siteKey() !== null ? ['turnstile' => ['siteKey' => $this->turnstile->siteKey()]] : []),
            ...($i18n['area'] === 'admin' && Module::disabled() !== [] ? ['disabledModules' => Module::disabled()] : []),
            ...($i18n['area'] === 'public' && Module::Search->isEnabled() ? ['search' => [
                'url' => $this->urlGenerator->url('search.index'),
                'suggestionsUrl' => $this->urlGenerator->url('search.suggestions'),
            ]] : []),
            ...(config('demo.enabled') ? ['demo' => true] : []),
        ];
    }

    /**
     * The panel menu the signed-in user may see.
     *
     * @return array{adminMenu?: \Closure(): array{groups: list<AdminMenuGroupData>, footer: list<AdminMenuItemData>}}
     */
    protected function panelMenu(Request $request, string $area): array
    {
        $user = $request->user();

        if ($area !== 'admin' || $user === null) {
            return [];
        }

        return ['adminMenu' => fn (): array => $this->adminMenu->handle($user)];
    }

    /**
     * Lazily resolved header and footer menus, shared only with public pages.
     *
     * @return array<string, \Closure(): NavigationData>
     */
    protected function publicNavigation(string $area, string $locale): array
    {
        if ($area !== 'public') {
            return [];
        }

        return ['navigation' => fn () => $this->navigation->shared($locale)];
    }

    /**
     * Contact form of the dialog that public pages open from a contact link.
     * Optional: sent, with a fresh token, only when the dialog asks for it.
     *
     * @return array{contactModal?: OptionalProp}
     */
    protected function contactModal(string $area, string $locale): array
    {
        if ($area !== 'public') {
            return [];
        }

        return ['contactModal' => Inertia::optional(fn (): ContactFormData => $this->contactForms->dialogForm($locale))];
    }

    /**
     * Lazily resolved cookie consent state, shared only with public pages
     * (the banner and the scripts it allows).
     *
     * @return array<string, \Closure(): ConsentData>
     */
    protected function cookieConsent(Request $request, string $area, string $locale): array
    {
        if ($area !== 'public') {
            return [];
        }

        return ['consent' => fn () => $this->consent->forRequest($request, $locale)];
    }

    /**
     * Language alternates of the current public route for the locale
     * switcher. Routes whose parameters are translated per locale (e.g. page
     * slugs) are skipped: substituting the same value in every locale would
     * produce wrong URLs, so their controllers share the correct alternates
     * themselves (`Inertia::share('i18n.alternateUrls', ...)`).
     *
     * @return array<string, string>
     */
    protected function alternateUrls(Request $request): array
    {
        $currentRoute = $request->route();
        $currentRouteName = $currentRoute ? $currentRoute->getName() : null;

        if (! $currentRoute || ! $currentRouteName) {
            return $this->urlGenerator->getAlternateUrls('home');
        }

        $baseRouteName = str_starts_with($currentRouteName, 'localized.')
            ? substr($currentRouteName, 10)
            : $currentRouteName;

        if (! Route::has($baseRouteName)) {
            return $this->urlGenerator->getAlternateUrls('home');
        }

        if (in_array($baseRouteName, self::TRANSLATED_PARAMETER_ROUTES, true)) {
            return [];
        }

        $parameters = $currentRoute->parameters();
        unset($parameters['locale']);

        return $this->urlGenerator->getAlternateUrls($baseRouteName, $parameters);
    }

    /**
     * Organization name before the settings are saved: `seo.organization.name`,
     * then the site name.
     */
    protected function organizationName(): string
    {
        $configured = config('seo.organization.name');

        return is_string($configured) && $configured !== ''
            ? $configured
            : $this->siteSettings->siteName();
    }

    /**
     * Site-wide SEO defaults. The canonical URL is the current URL without
     * the query string; public URLs already carry their locale prefix and
     * the default locale alias (`/{default}/...`) redirects to it.
     */
    protected function seoDefaults(Request $request): SeoDefaultsData
    {
        $appUrl = url('/');
        $organizationUrl = config('seo.organization.url');
        $organizationLogo = config('seo.organization.logo');
        $siteLogo = $this->siteSettings->current()->logo;

        return new SeoDefaultsData(
            siteName: $this->siteSettings->siteName(),
            canonical: $request->url(),
            defaultImage: $this->siteSettings->defaultImageUrl(),
            defaultTitle: $this->siteSettings->defaultTitle(),
            defaultDescription: $this->siteSettings->defaultDescription(),
            organization: new SeoOrganizationData(
                name: $this->siteSettings->exists()
                    ? $this->siteSettings->siteName()
                    : $this->organizationName(),
                url: is_string($organizationUrl) && $organizationUrl !== '' ? url($organizationUrl) : $appUrl,
                logo: $siteLogo !== null
                    ? $siteLogo->src
                    : (is_string($organizationLogo) && $organizationLogo !== '' ? url($organizationLogo) : null),
            ),
            noindex: $this->siteSettings->isNoindex(),
            feedUrl: $this->siteSettings->isNoindex() || $this->siteSettings->isComingSoon()
                ? null
                : $this->feed->url($this->localization->getCurrentLocale()),
        );
    }
}
