/** Anchor of the contact section (`App\Enums\HomeSectionAnchor::Contact`). */
const CONTACT_HASH = '#contact';

/** The home page in the default or a prefixed locale. */
const HOME_PATH = /^\/(?:[a-z]{2}\/?)?$/;

/**
 * The contact link behind a click that should open the form in a dialog:
 * it points at the contact section, and that section is not on this page.
 * Null leaves the click alone (scrolling, new tab, any other link).
 */
export function contactLinkToOpen(event: MouseEvent): string | null {
    if (
        event.defaultPrevented ||
        event.button !== 0 ||
        event.metaKey ||
        event.ctrlKey ||
        event.shiftKey ||
        event.altKey ||
        !(event.target instanceof Element)
    ) {
        return null;
    }

    const link = event.target.closest('a[href]');

    if (
        !(link instanceof HTMLAnchorElement) ||
        (link.target !== '' && link.target !== '_self')
    ) {
        return null;
    }

    const url = new URL(link.href, window.location.href);

    if (url.origin !== window.location.origin || url.hash !== CONTACT_HASH) {
        return null;
    }

    const opens =
        url.pathname === window.location.pathname
            ? document.getElementById(CONTACT_HASH.slice(1)) === null
            : HOME_PATH.test(url.pathname);

    return opens ? url.href : null;
}
