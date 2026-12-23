import { router } from '@inertiajs/react';
import { useEffect, useRef } from 'react';

type VisitTarget = { url: string; method: string };

/**
 * Runs `onSuccess` after every successful visit to the route, also after one
 * PasswordConfirmationModal repeated: the repeated visit does not carry the
 * callbacks of the first one, so `onSuccess` of the form never runs then.
 */
export function useVisitSuccess(target: VisitTarget, onSuccess: () => void) {
    const latest = useRef({ target, onSuccess });

    useEffect(() => {
        latest.current = { target, onSuccess };
    });

    useEffect(() => {
        const pending = new Set<string>();

        const removeStart = router.on('start', ({ detail: { visit } }) => {
            const { url, method } = latest.current.target;

            if (
                visit.method === method &&
                visit.url.pathname ===
                    new URL(url, window.location.origin).pathname
            ) {
                pending.add(visit.id);
            }
        });
        const removeSuccess = router.on('success', ({ detail }) => {
            if (detail.visitId && pending.delete(detail.visitId)) {
                latest.current.onSuccess();
            }
        });
        const removeFinish = router.on('finish', ({ detail: { visit } }) => {
            pending.delete(visit.id);
        });

        return () => {
            removeStart();
            removeSuccess();
            removeFinish();
        };
    }, []);
}
