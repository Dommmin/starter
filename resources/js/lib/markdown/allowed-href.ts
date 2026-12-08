const ALLOWED_PROTOCOLS = new Set(['http:', 'https:', 'mailto:']);

/**
 * Only absolute http(s) and mailto addresses are accepted. One allowlist for
 * the rich text editor, the markdown editor and the visual-mode guard; the
 * public renderer strips every other protocol when it sanitises.
 */
export function isAllowedHref(href: string): boolean {
    try {
        return ALLOWED_PROTOCOLS.has(new URL(href.trim()).protocol);
    } catch {
        return false;
    }
}
