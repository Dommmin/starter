<!DOCTYPE html>
{{-- Admin panel pages (admin/*) use the admin surface; keep in sync with surfaceFor() in resources/js/lib/page-resolver.ts --}}
@php($surface = str_starts_with($page['component'], 'admin/') ? 'admin' : null)
{{-- Accent and typography presets from the site settings (accent falls back to APP_ACCENT), the installation's visual direction (APP_DIRECTION); defaults need no attribute. --}}
@php($siteAppearance ??= app(\App\Repositories\Settings\SiteSettingsRepository::class)->appearance())
@php($accent = $siteAppearance->accent)
@php($typography = $siteAppearance->typography)
@php($direction = $siteAppearance->direction)
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app(\App\Services\Localization\LocalizationConfig::class)->getDirection(app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark']) @if($surface) data-surface="{{ $surface }}" @endif @if($accent !== \App\Enums\AccentColor::Default) data-accent="{{ $accent->value }}" @endif @if($typography !== \App\Enums\TypographyPreset::Default) data-typography="{{ $typography->value }}" @endif @if($direction !== \App\Enums\VisualDirection::Default) data-direction="{{ $direction->value }}" @endif data-theme-default="{{ $siteAppearance->defaultTheme->value }}">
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

        {{-- Pre-CSS background to avoid a flash; keep in sync with --background in app.css --}}
        <style nonce="{{ Vite::cspNonce() }}">
            html {
                background-color: oklch(0.985 0.005 85);
            }

            html.dark {
                background-color: oklch(0.14 0.005 85);
            }

            html[data-surface="admin"] {
                background-color: oklch(0.984 0.003 255);
            }

            html.dark[data-surface="admin"] {
                background-color: oklch(0.165 0.006 260);
            }
        </style>

        @if($siteAppearance->faviconUrl)
            <link rel="icon" href="{{ $siteAppearance->faviconUrl }}" type="{{ $siteAppearance->faviconType }}">
            <link rel="apple-touch-icon" href="{{ $siteAppearance->faviconUrl }}">
        @else
            <link rel="icon" href="/favicon.ico" sizes="any">
            <link rel="icon" href="/favicon.svg" type="image/svg+xml">
            <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        @endif

        @if($siteAppearance->googleSiteVerification)
            <meta name="google-site-verification" content="{{ $siteAppearance->googleSiteVerification }}">
        @endif

        @fonts

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>{{ config('app.name', 'Laravel') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
