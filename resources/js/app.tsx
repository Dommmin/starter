import { createInertiaApp, router } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import PasswordConfirmationModal from '@/components/password-confirmation-modal';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeAccessibilityPreferences } from '@/hooks/use-accessibility-preferences';
import { initializeTheme } from '@/hooks/use-appearance';

import { I18nProvider } from '@/i18n';
import { documentTitle } from '@/lib/document-title';
import { loadPage, resolveLayout, syncSurface } from '@/lib/page-resolver';
import { rememberVisitStart } from '@/lib/visit-source';

// Per-request CSP nonce from the root template (SetContentSecurityPolicy);
// Inertia applies it to the styles it injects (progress bar, error dialog).
// This module is also the SSR entry, where there is no document.
const cspNonce =
    typeof document === 'undefined'
        ? undefined
        : document.querySelector<HTMLMetaElement>('meta[property="csp-nonce"]')
              ?.nonce;

void createInertiaApp({
    title: documentTitle,
    resolve: loadPage,
    layout: resolveLayout,
    strictMode: true,
    nonce: cspNonce,
    withApp(app, { page }) {
        return (
            <TooltipProvider delayDuration={0}>
                <I18nProvider initialPage={page}>
                    <PasswordConfirmationModal>{app}</PasswordConfirmationModal>
                </I18nProvider>
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on load...
initializeTheme();
initializeAccessibilityPreferences();
rememberVisitStart();

router.on('navigate', (event) => {
    const { component, props } = event.detail.page;

    syncSurface(component, props.direction, props.appliesCustomCss);
});
