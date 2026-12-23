{{-- Only in a document that previews a theme: keeps the way out of it (ThemePreviewNotice) usable. Custom CSS that hides or covers the page in an ordinary way does not remove the notice; whatever it does, the panel can end the preview. Include it before every stylesheet: with !important the first layer wins, also over rules outside layers. --}}
<style id="theme-preview-guard" nonce="{{ Vite::cspNonce() }}">
    @layer {
        html, body {
            display: block !important;
            visibility: visible !important;
        }

        [data-slot='theme-preview-notice'] {
            position: fixed !important;
            display: flex !important;
            transform: none !important;
        }

        [data-slot='theme-preview-notice'] > * {
            display: inline-flex !important;
        }

        [data-slot='theme-preview-notice'],
        [data-slot='theme-preview-notice'] * {
            visibility: visible !important;
            opacity: 1 !important;
            pointer-events: auto !important;
        }

        /* The end of the page, the phone menu and dialogs stay clear of the notice. */
        html {
            --theme-preview-clearance: 9rem;
        }

        body,
        [data-slot='mobile-nav-panel'] {
            padding-bottom: var(--theme-preview-clearance) !important;
        }

        [role$='dialog']:not([data-slot='mobile-nav-panel']) {
            max-height: calc(100dvh - 2 * var(--theme-preview-clearance)) !important;
            overflow-y: auto !important;
        }

        /* A dialog lies over the cookie banner, so the notice need not rise above it. */
        body:has([role$='dialog']) [data-slot='theme-preview-notice'] {
            bottom: max(1rem, env(safe-area-inset-bottom)) !important;
        }

        @media (width >= 40rem) {
            html {
                --theme-preview-clearance: 6rem;
            }
        }
    }
</style>
