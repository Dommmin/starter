import { usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { useTranslation } from '@/i18n';

type TurnstileApi = {
    render: (
        element: HTMLElement,
        options: {
            sitekey: string;
            callback: (token: string) => void;
            'expired-callback': () => void;
            'error-callback': () => void;
        },
    ) => string;
    reset: (widgetId?: string) => void;
    remove: (widgetId?: string) => void;
};

declare global {
    interface Window {
        turnstile?: TurnstileApi;
    }
}

const SCRIPT_SRC =
    'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';

let scriptPromise: Promise<TurnstileApi> | null = null;

/** Loads Cloudflare's script once per page; rejects when it cannot load. */
function loadTurnstile(): Promise<TurnstileApi> {
    if (window.turnstile) {
        return Promise.resolve(window.turnstile);
    }

    scriptPromise ??= new Promise<TurnstileApi>((resolve, reject) => {
        const script = document.createElement('script');
        script.src = SCRIPT_SRC;
        script.async = true;
        script.onload = () =>
            window.turnstile
                ? resolve(window.turnstile)
                : reject(new Error('turnstile'));
        script.onerror = () => {
            scriptPromise = null;
            reject(new Error('turnstile'));
        };
        document.head.appendChild(script);
    });

    return scriptPromise;
}

type TurnstileFieldProps = {
    /** Receives the one-time token, or '' once it expired or failed. */
    onToken: (token: string) => void;
    /** Server error shown under the challenge. */
    error?: string;
    /** Change it after each submit: a token is valid once, so the challenge restarts. */
    resetKey?: number;
};

/**
 * Cloudflare Turnstile challenge of the public forms. Renders nothing
 * unless the server shares a site key (Turnstile on in the panel); the
 * script loads only then, on the page with the form.
 */
export function TurnstileField({
    onToken,
    error,
    resetKey = 0,
}: TurnstileFieldProps) {
    const { turnstile } = usePage().props;
    const { t } = useTranslation();
    const container = useRef<HTMLDivElement>(null);
    const widgetId = useRef<string | undefined>(undefined);
    const handler = useRef(onToken);
    const siteKey = turnstile?.siteKey;

    useEffect(() => {
        handler.current = onToken;
    }, [onToken]);

    useEffect(() => {
        const element = container.current;

        if (!siteKey || !element) {
            return;
        }

        let cancelled = false;

        loadTurnstile()
            .then((api) => {
                if (cancelled) {
                    return;
                }

                widgetId.current = api.render(element, {
                    sitekey: siteKey,
                    callback: (token) => handler.current(token),
                    'expired-callback': () => handler.current(''),
                    'error-callback': () => handler.current(''),
                });
            })
            .catch(() => handler.current(''));

        return () => {
            cancelled = true;

            if (widgetId.current !== undefined) {
                window.turnstile?.remove(widgetId.current);
                widgetId.current = undefined;
            }
        };
    }, [siteKey]);

    useEffect(() => {
        if (resetKey > 0 && widgetId.current !== undefined) {
            window.turnstile?.reset(widgetId.current);
            handler.current('');
        }
    }, [resetKey]);

    if (!siteKey) {
        return null;
    }

    return (
        <div className="flex flex-col gap-2">
            <div
                ref={container}
                role="group"
                aria-label={t('turnstile.label')}
            />
            {error && (
                <p role="alert" className="text-xs text-status-danger">
                    {error}
                </p>
            )}
        </div>
    );
}
