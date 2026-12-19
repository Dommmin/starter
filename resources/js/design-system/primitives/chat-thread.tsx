import { useEffect, useRef } from 'react';
import type { ReactNode } from 'react';

/** Pixels of unread text under which the reader counts as "at the bottom". */
const BOTTOM_THRESHOLD_PX = 24;

export type ChatThreadProps = {
    /** Accessible name of the log. */
    label: string;
    children: ReactNode;
    className?: never;
    style?: never;
};

function prefersReducedMotion(): boolean {
    return (
        typeof window.matchMedia === 'function' &&
        window.matchMedia('(prefers-reduced-motion: reduce)').matches
    );
}

/**
 * The messages of a conversation as a polite live region. A new message
 * scrolls into view only when the reader already sits at the bottom, so
 * reading older messages is never interrupted.
 */
export function ChatThread({ label, children }: ChatThreadProps) {
    const logRef = useRef<HTMLDivElement | null>(null);
    const isAtBottom = useRef(true);
    const hasPainted = useRef(false);

    useEffect(() => {
        const log = logRef.current;
        const isFirstPaint = !hasPainted.current;

        hasPainted.current = true;

        if (log === null || !isAtBottom.current) {
            return;
        }

        if (typeof log.scrollTo !== 'function') {
            return;
        }

        // The first paint jumps: there is no earlier position to animate
        // from, and a smooth scroll would report the reader as "not at the
        // bottom" while it runs.
        log.scrollTo({
            top: log.scrollHeight,
            behavior:
                isFirstPaint || prefersReducedMotion() ? 'auto' : 'smooth',
        });
    }, [children]);

    function onScroll() {
        const log = logRef.current;

        if (log === null) {
            return;
        }

        isAtBottom.current =
            log.scrollHeight - log.scrollTop - log.clientHeight <=
            BOTTOM_THRESHOLD_PX;
    }

    return (
        <div
            ref={logRef}
            role="log"
            aria-live="polite"
            aria-label={label}
            onScroll={onScroll}
            className="flex max-h-[60vh] flex-col gap-4 overflow-y-auto"
        >
            {children}
        </div>
    );
}
