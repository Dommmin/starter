import { router } from '@inertiajs/react';
import { useEffect } from 'react';

/* Used by PublicChrome only; not re-exported from the barrel. */

/** The delay and lifetime Inertia's own `<Link prefetch>` uses. */
const HOVER_DELAY_MS = 75;
const CACHE_FOR = '30s';

/**
 * Paths of this site that do not answer with an Inertia page (files, panel
 * downloads, ops tools) or must not be fetched ahead: signed and secret
 * links, and account pages, where a prefetched "confirm your password"
 * answer would be replayed instead of the visit that follows the
 * confirmation. The optional first segment is a locale prefix.
 */
const SERVER_PATHS =
    /^(\/[a-z]{2})?\/(admin|settings|user|storage|newsletter-subscriptions|shared-preview|email\/verify|health|up|horizon|telescope|pulse|demo|dev-login)(\/|$)/;

/**
 * The address to visit through Inertia when the browser would otherwise load
 * it as a new document; null when the link has to stay with the browser.
 */
export function spaHref(
    anchor: HTMLAnchorElement,
    current: URL,
): string | null {
    const href = anchor.getAttribute('href');

    if (
        !href ||
        href.startsWith('#') ||
        !URL.canParse(href, current) ||
        (anchor.target && anchor.target !== '_self') ||
        anchor.hasAttribute('download') ||
        anchor.hasAttribute('data-full-reload')
    ) {
        return null;
    }

    const url = new URL(href, current);
    const isFile = /\.[a-z0-9]+$/i.test(url.pathname);
    const isSamePageAnchor =
        url.hash !== '' &&
        url.pathname === current.pathname &&
        url.search === current.search;

    if (
        url.origin !== current.origin ||
        isFile ||
        isSamePageAnchor ||
        SERVER_PATHS.test(url.pathname)
    ) {
        return null;
    }

    return `${url.pathname}${url.search}${url.hash}`;
}

function anchorOf(target: EventTarget | null): HTMLAnchorElement | null {
    return target instanceof Element ? target.closest('a') : null;
}

/**
 * Gives plain `<a>` elements the behaviour of an Inertia link: no full reload
 * and a prefetch on hover. Needed where the markup is not ours to write, like
 * the HTML of the editor or rendered markdown. Links that Inertia already
 * handles have prevented the default before the event gets here.
 */
export function useSpaLinks(): void {
    useEffect(() => {
        let hovered: HTMLAnchorElement | null = null;
        let timer: number | undefined;

        const hrefOf = (anchor: HTMLAnchorElement) =>
            spaHref(anchor, new URL(window.location.href));

        const onClick = (event: MouseEvent) => {
            const anchor = anchorOf(event.target);

            if (
                !anchor ||
                event.defaultPrevented ||
                event.button !== 0 ||
                event.metaKey ||
                event.ctrlKey ||
                event.shiftKey ||
                event.altKey
            ) {
                return;
            }

            const href = hrefOf(anchor);

            if (href) {
                event.preventDefault();
                router.visit(href);
            }
        };

        const onMouseOver = (event: MouseEvent) => {
            const anchor = anchorOf(event.target);

            if (anchor === hovered) {
                return;
            }

            window.clearTimeout(timer);
            hovered = anchor;
            const href = anchor && hrefOf(anchor);

            if (href) {
                timer = window.setTimeout(() => {
                    router.prefetch(
                        href,
                        { method: 'get' },
                        { cacheFor: CACHE_FOR },
                    );
                }, HOVER_DELAY_MS);
            }
        };

        document.addEventListener('click', onClick);
        document.addEventListener('mouseover', onMouseOver);

        return () => {
            window.clearTimeout(timer);
            document.removeEventListener('click', onClick);
            document.removeEventListener('mouseover', onMouseOver);
        };
    }, []);
}
