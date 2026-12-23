import { useEffect, useState } from 'react';

const BOTTOM_BARS = '[data-bottom-bar]';

/**
 * Height of the viewport bottom covered by the bars marked `data-bottom-bar`
 * (the cookie banner, the notice of a theme preview), so a floating button
 * can rise above them. `selector` narrows down which bars count. A bar without
 * height counts for nothing: custom CSS may hide the banner.
 */
export function bottomBarOverlap(selector = BOTTOM_BARS): number {
    const bars = document.querySelectorAll<HTMLElement>(selector);

    return Math.max(
        0,
        ...Array.from(bars, (bar) => {
            const { top, height } = bar.getBoundingClientRect();

            return height === 0 ? 0 : window.innerHeight - top;
        }),
    );
}

/** Calls `update` now and whenever scrolling or layout may have moved things. */
export function watchViewport(update: () => void): () => void {
    let frame = 0;
    const schedule = () => {
        if (frame === 0) {
            frame = window.requestAnimationFrame(() => {
                frame = 0;
                update();
            });
        }
    };

    update();
    window.addEventListener('scroll', schedule, { passive: true });
    window.addEventListener('resize', schedule);
    // The page height changes when the bar appears, resizes or closes.
    const observer =
        typeof ResizeObserver === 'undefined'
            ? null
            : new ResizeObserver(schedule);
    observer?.observe(document.body);

    return () => {
        window.removeEventListener('scroll', schedule);
        window.removeEventListener('resize', schedule);
        observer?.disconnect();
        window.cancelAnimationFrame(frame);
    };
}

/**
 * Inline style lifting an element fixed to the bottom above the bar, at most
 * so far that `room` is left for it below the top of the window.
 */
export function aboveBottomBar(overlap: number, room = '4rem') {
    return overlap > 0
        ? {
              bottom: `calc(min(max(1rem, env(safe-area-inset-bottom)) + ${overlap}px, 100dvh - ${room}))`,
          }
        : undefined;
}

export function useBottomBarOverlap(selector = BOTTOM_BARS): number {
    const [overlap, setOverlap] = useState(0);

    useEffect(
        () => watchViewport(() => setOverlap(bottomBarOverlap(selector))),
        [selector],
    );

    return overlap;
}
