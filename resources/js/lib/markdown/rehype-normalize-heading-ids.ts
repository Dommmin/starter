import { visit } from 'unist-util-visit';
import { slugify } from '@/lib/slug';

// Variation selectors VS15/VS16, zero-width space, ZWNJ, ZWJ, word joiner.
// Alternation rather than a character class: a class grouping ZWJ and VS16
// reads as a grapheme sequence to the linter.
const INVISIBLE = /\uFE0E|\uFE0F|\u200B|\u200C|\u200D|\u2060/g;

type Element = {
    tagName?: string;
    properties?: { id?: unknown; href?: unknown };
};

function decodeFragment(fragment: string): string {
    try {
        return decodeURIComponent(fragment);
    } catch {
        return fragment;
    }
}

/**
 * Make generated heading ids plain ASCII (`sprawdź-ścieżkę` →
 * `sprawdz-sciezke`) and point the links written in the text at them.
 * Inertia looks an anchor up by the percent-encoded hash, so it never finds
 * an id with other characters and scrolls to the top instead. Invisible
 * characters (emoji variation selectors, zero-width joiners) go too.
 *
 * Runs after `rehype-slug` and before `rehype-autolink-headings` so the
 * anchor href is built from the final id.
 */
export function rehypeNormalizeHeadingIds() {
    return (tree: unknown): void => {
        const headings: Element[] = [];
        const links: Element[] = [];

        visit(tree as never, 'element', (node: Element) => {
            if (
                /^h[1-6]$/.test(node.tagName ?? '') &&
                typeof node.properties?.id === 'string'
            ) {
                headings.push(node);
            } else if (node.tagName === 'a') {
                links.push(node);
            }
        });

        const used = new Set(headings.map((node) => node.properties?.id));
        const renamed = new Map<string, string>();

        for (const node of headings) {
            const id = node.properties?.id as string;
            const visible = id
                .replace(INVISIBLE, '')
                .replace(/^[\s-]+|[\s-]+$/g, '')
                .replace(/-{2,}/g, '-');
            const base = /[^\x20-\x7E]/.test(visible)
                ? slugify(visible) || visible
                : visible;

            if (!base || base === id) {
                continue;
            }

            let next = base;

            for (let count = 1; used.has(next); count += 1) {
                next = `${base}-${count}`;
            }

            used.add(next);
            renamed.set(id, next);
            node.properties = { ...node.properties, id: next };
        }

        for (const node of links) {
            const href = node.properties?.href;

            if (typeof href !== 'string' || !href.startsWith('#')) {
                continue;
            }

            const next = renamed.get(decodeFragment(href.slice(1)));

            if (next) {
                node.properties = { ...node.properties, href: `#${next}` };
            }
        }
    };
}
