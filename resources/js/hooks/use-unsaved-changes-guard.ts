import { router } from '@inertiajs/react';
import { useEffect } from 'react';

/**
 * Asks before a navigation that would throw away the edits of a dirty form.
 *
 * Prefetches (hovering a link of the menu), form submissions and reloads of the
 * current page keep the form, so they pass without a question.
 */
export function useUnsavedChangesGuard(isDirty: boolean, message: string) {
    useEffect(() => {
        if (!isDirty) {
            return;
        }

        return router.on('before', (event) => {
            const { method, url, prefetch } = event.detail.visit;

            if (
                prefetch ||
                method !== 'get' ||
                url.pathname === window.location.pathname
            ) {
                return;
            }

            if (!window.confirm(message)) {
                event.preventDefault();
            }
        });
    }, [isDirty, message]);
}
