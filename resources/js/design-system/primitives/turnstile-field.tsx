import { usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { useTranslation } from '@/i18n';

type TurnstileApi = {
    render: (
        container: HTMLElement,
        options: {
            sitekey: string;
            callback: (token: string) => void;
            'expired-callback': () => void;
            'error-callback': () => void;
        },
    ) => string;
    reset: (widgetId: string) => void;
    remove: (widgetId: string) => void;
};

declare global {
    interface Window {
        turnstile?: TurnstileApi;
    }
}

const SCRIPT_URL =
    'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';

let scriptPromise: Promise<void> | undefined;

/** Loads Cloudflare's script once, on the first form that asks for it. */
function loadScript(): Promise<void> {
    scriptPromise ??= new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = SCRIPT_URL;
        script.async = true;
        script.onload = () => resolve();
        script.onerror = () => {
            scriptPromise = undefined;
            reject(new Error('turnstile'));
        };
        document.head.append(script);
    });

    return scriptPromise;
}

export type TurnstileFieldProps = {
    /** Receives the single-use token, or an empty string when it expires or fails. */
    onToken: (token: string) => void;
    /** Raise it after each submission to ask for a fresh token. */
    resetSignal?: number;
    /** Server error of the token field, shown under the widget. */
    error?: string;
    className?: never;
    style?: never;
};

/**
 * Cloudflare Turnstile challenge of a public form. Renders nothing while the
 * site has no keys (`turnstileSiteKey` shared prop), so a form can always
 * include it. The script loads only when a form with the challenge is shown;
 * the token is verified on the server and works once, so the form raises
 * `resetSignal` after every submission.
 */
export function TurnstileField({
    onToken,
    resetSignal = 0,
    error,
}: TurnstileFieldProps) {
    const { t } = useTranslation();
    const siteKey = usePage().props.turnstileSiteKey;
    const container = useRef<HTMLDivElement>(null);
    const widget = useRef<string | undefined>(undefined);
    const callback = useRef(onToken);
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        callback.current = onToken;
    }, [onToken]);

    useEffect(() => {
        if (!siteKey) {
            return;
        }

        let cancelled = false;

        loadScript()
            .then(() => {
                if (cancelled || !container.current || !window.turnstile) {
                    return;
                }

                widget.current = window.turnstile.render(container.current, {
                    sitekey: siteKey,
                    callback: (token) => {
                        setFailed(false);
                        callback.current(token);
                    },
                    'expired-callback': () => callback.current(''),
                    'error-callback': () => {
                        setFailed(true);
                        callback.current('');
                    },
                });
            })
            .catch(() => setFailed(true));

        return () => {
            cancelled = true;

            if (widget.current !== undefined) {
                window.turnstile?.remove(widget.current);
                widget.current = undefined;
            }
        };
    }, [siteKey]);

    useEffect(() => {
        if (resetSignal > 0 && widget.current !== undefined) {
            window.turnstile?.reset(widget.current);
            callback.current('');
        }
    }, [resetSignal]);

    if (!siteKey) {
        return null;
    }

    const message = error ?? (failed ? t('turnstile.loadFailed') : undefined);

    return (
        <div className="flex flex-col gap-1">
            <div ref={container} />
            {message && (
                <p role="alert" className="text-xs text-status-danger">
                    {message}
                </p>
            )}
        </div>
    );
}
