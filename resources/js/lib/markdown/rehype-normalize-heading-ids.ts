import { visit } from 'unist-util-visit';

// Variation selectors VS15/VS16, zero-width space, ZWNJ, ZWJ, word joiner.
// Alternation rather than a character class: a class grouping ZWJ and VS16
// reads as a grapheme sequence to the linter.
const INVISIBLE = /\uFE0E|\uFE0F|\u200B|\u200C|\u200D|\u2060/g;

/**
 * Strip invisible characters (emoji variation selectors, zero-width joiners)
 * from generated heading ids, so an in-page anchor link always lands on the
 * heading the author sees.
 *
 * Runs after `rehype-slug` and before `rehype-autolink-headings` so the
 * anchor href is built from the cleaned id.
 */
export function rehypeNormalizeHeadingIds() {
    return (tree: unknown): void => {
        visit(
            tree as never,
            'element',
            (node: { tagName?: string; properties?: { id?: unknown } }) => {
                if (
                    !node.tagName ||
                    !/^h[1-6]$/.test(node.tagName) ||
                    typeof node.properties?.id !== 'string'
                ) {
                    return;
                }

                const cleaned = node.properties.id
                    .replace(INVISIBLE, '')
                    .replace(/^[\s-]+|[\s-]+$/g, '')
                    .replace(/-{2,}/g, '-');

                if (cleaned && cleaned !== node.properties.id) {
                    node.properties.id = cleaned;
                }
            },
        );
    };
}
