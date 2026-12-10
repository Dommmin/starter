/**
 * How this visit started, kept in memory only: no cookie and no storage, and
 * nothing leaves the browser unless a form is sent. A full reload or a new tab
 * starts a new visit.
 */
type VisitStart = {
    landing: string;
    referrer: string;
    utm_source?: string;
    utm_medium?: string;
    utm_campaign?: string;
};

let start: VisitStart | undefined;

/** Call once when the app boots, before any client-side navigation. */
export function rememberVisitStart(): void {
    if (typeof window === 'undefined' || start) {
        return;
    }

    const query = new URLSearchParams(window.location.search);

    start = {
        landing: window.location.pathname,
        referrer: document.referrer,
        utm_source: query.get('utm_source') ?? undefined,
        utm_medium: query.get('utm_medium') ?? undefined,
        utm_campaign: query.get('utm_campaign') ?? undefined,
    };
}

/** The visit plus the page being viewed now, sent along with a form. */
export function visitSource(): Partial<VisitStart> & { page: string } {
    return { ...start, page: window.location.pathname };
}
