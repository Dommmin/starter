import { usePage } from '@inertiajs/react';

/**
 * hreflang => absolute URL of the language versions of the current public
 * page, shared by the server (empty when the page has a single language).
 */
export function useAlternateUrls(): Record<string, string> {
    const { props } = usePage();

    return (
        (props as { i18n?: { alternateUrls?: Record<string, string> } }).i18n
            ?.alternateUrls ?? {}
    );
}
