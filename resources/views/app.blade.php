<!DOCTYPE html>
{{-- Admin panel pages (admin/*) use the admin surface; keep in sync with surfaceFor() in resources/js/lib/page-resolver.ts --}}
@php($surface = str_starts_with($page['component'], 'admin/') ? 'admin' : null)
{{-- Theme of the request (App\Themes); neither its tokens nor its composition reach the admin surface. The composition is data-direction, the default needs no attribute; keep in sync with syncSurface() in resources/js/lib/page-resolver.ts --}}
@php($siteAppearance ??= app(\App\Repositories\Settings\SiteSettingsRepository::class)->appearance())
@php($direction = $siteAppearance->direction)
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app(\App\Services\Localization\LocalizationConfig::class)->getDirection(app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark', 'block!' => $siteAppearance->isThemePreview]) @if($surface) data-surface="{{ $surface }}" @endif data-theme="{{ $siteAppearance->baseTheme }}" @if($surface === null && $direction !== \App\Enums\VisualDirection::Default) data-direction="{{ $direction->value }}" @endif data-theme-default="{{ $siteAppearance->defaultTheme->value }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- Nonce for inline tags and for the Vite dev client (config/csp.php, SetContentSecurityPolicy) --}}
        <meta property="csp-nonce" nonce="{{ Vite::cspNonce() }}">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script nonce="{{ Vite::cspNonce() }}">
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }

                {{-- Accessibility preferences before the first paint; keep in sync with use-accessibility-preferences.tsx --}}
                try {
                    const a11y = JSON.parse(localStorage.getItem('a11y-preferences') || '{}') || {};
                    const root = document.documentElement;

                    if (a11y.textSize === 'large' || a11y.textSize === 'larger') {
                        root.dataset.textSize = a11y.textSize;
                    }
                    if (a11y.highContrast === true) {
                        root.dataset.contrast = 'more';
                    }
                    if (a11y.reduceMotion === true) {
                        root.dataset.motion = 'reduce';
                    }
                    if (a11y.underlineLinks === true) {
                        root.dataset.links = 'underline';
                    }
                } catch (error) {}
            })();
        </script>

        {{-- Pre-CSS background to avoid a flash; the admin values mirror app.css --}}
        <style nonce="{{ Vite::cspNonce() }}">
            html {
                background-color: {{ $siteAppearance->backgrounds['light'] }};
            }

            html.dark {
                background-color: {{ $siteAppearance->backgrounds['dark'] }};
            }

            html[data-surface="admin"] {
                background-color: #f5f6fb;
            }

            html.dark[data-surface="admin"] {
                background-color: #12141f;
            }
        </style>

        @if($siteAppearance->faviconUrl)
            <link rel="icon" href="{{ $siteAppearance->faviconUrl }}" type="{{ $siteAppearance->faviconType }}">
            <link rel="apple-touch-icon" href="{{ $siteAppearance->appleTouchIconUrl ?? $siteAppearance->faviconUrl }}">
        @else
            <link rel="icon" href="/favicon.ico" sizes="any">
            <link rel="icon" href="/favicon.svg" type="image/svg+xml">
            <link rel="apple-touch-icon" href="{{ $siteAppearance->appleTouchIconUrl ?? '/apple-touch-icon.png' }}">
        @endif

        {{-- Installable without a service worker; routes/seo.php --}}
        <link rel="manifest" href="{{ route('manifest', absolute: false) }}">
        <meta name="theme-color" content="{{ $siteAppearance->backgrounds['light'] }}" media="(prefers-color-scheme: light)">
        <meta name="theme-color" content="{{ $siteAppearance->backgrounds['dark'] }}" media="(prefers-color-scheme: dark)">

        @if($siteAppearance->googleSiteVerification)
            <meta name="google-site-verification" content="{{ $siteAppearance->googleSiteVerification }}">
        @endif

        @fonts

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        @if($siteAppearance->themeStylesheets !== [])
            @vite($siteAppearance->themeStylesheets)
        @endif
        {{-- Values are checked by ThemeValidator. --}}
        @if($siteAppearance->themeCss !== '')
            <style nonce="{{ Vite::cspNonce() }}">{!! $siteAppearance->themeCss !!}</style>
        @endif
        {{-- Custom CSS of the theme, checked by CustomCssValidator. Never in the panel; on the sign-in and account pages `media` switches it off (App\Themes\CustomCssPages), and syncSurface() keeps that current across Inertia visits. --}}
        @if($siteAppearance->themeCustomCss !== null && ! app(\App\Themes\CustomCssPages::class)->isPanel(request()))
            <style id="theme-custom-css" nonce="{{ Vite::cspNonce() }}" media="{{ ($page['props']['appliesCustomCss'] ?? false) ? 'all' : 'not all' }}">{!! $siteAppearance->themeCustomCss !!}</style>
        @endif
        <x-inertia::head>
            <title>{{ config('app.name', 'Laravel') }}</title>
        </x-inertia::head>
    </head>
    {{-- `block!` on both elements: custom CSS cannot hide the way out of a preview (ThemePreviewNotice). --}}
    <body @class(['font-sans antialiased', 'block!' => $siteAppearance->isThemePreview])>
        <x-inertia::app />
    </body>
</html>
