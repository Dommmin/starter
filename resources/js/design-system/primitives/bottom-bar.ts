import { useEffect, useState } from 'react';

/**
 * Height of the viewport bottom covered by a bar marked `data-bottom-bar`
 * (the cookie banner), so a floating button can rise above it.
 */
export function bottomBarOverlap(): number {
    const bar = document.querySelector<HTMLElement>('[data-bottom-bar]');

    if (!bar) {
        return 0;
    }

    return Math.max(0, window.innerHeight - bar.getBoundingClientRect().top);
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

/** Inline style lifting a button fixed to the bottom above the bar. */
export function aboveBottomBar(overlap: number) {
    return overlap > 0
        ? {
              bottom: `calc(max(1rem, env(safe-area-inset-bottom)) + ${overlap}px)`,
          }
        : undefined;
}

export function useBottomBarOverlap(): number {
    const [overlap, setOverlap] = useState(0);

    useEffect(() => watchViewport(() => setOverlap(bottomBarOverlap())), []);

    return overlap;
}
