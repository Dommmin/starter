import type { MarkdownToken } from '@tiptap/core';
import { mediaIdFromHref } from '@/lib/tiptap/media-image';
import { markdownManager } from '@/lib/tiptap/markdown-manager';
import { isAllowedHref } from './allowed-href';

/** Why the visual mode is refused for a body. */
export type MarkdownGuardReason =
    | 'table'
    | 'html'
    | 'footnote'
    | 'link'
    | 'image'
    | 'roundtrip';

export type MarkdownGuardResult =
    | { ok: true }
    | { ok: false; reason: MarkdownGuardReason };

/**
 * A token the visual schema cannot hold. Tables, raw HTML and footnotes have
 * no node; a link outside the allowlist and an image addressed by URL are
 * kept by the schema but not by the rules the editor enforces.
 */
function reasonOf(token: MarkdownToken): MarkdownGuardReason | null {
    switch (token.type) {
        case 'table':
            return 'table';
        case 'html':
            return 'html';
        case 'def':
            return typeof token.tag === 'string' && token.tag.startsWith('^')
                ? 'footnote'
                : null;
        case 'link':
            if (typeof token.raw === 'string' && token.raw.startsWith('[^')) {
                return 'footnote';
            }

            return typeof token.href === 'string' && isAllowedHref(token.href)
                ? null
                : 'link';
        case 'image':
            return typeof token.href === 'string' &&
                mediaIdFromHref(token.href) !== null
                ? null
                : 'image';
        default:
            return null;
    }
}

function findUnsupported(tokens: MarkdownToken[]): MarkdownGuardReason | null {
    for (const token of tokens) {
        const reason = reasonOf(token);

        if (reason !== null) {
            return reason;
        }

        const children = token.tokens ?? token.items;

        if (children) {
            const nested = findUnsupported(children);

            if (nested !== null) {
                return nested;
            }
        }
    }

    return null;
}

/**
 * Compares sources as text after removing what carries no meaning: line
 * endings, trailing spaces and repeated blank lines. Everything else counts,
 * so the visual mode never stores a body in another notation unnoticed.
 */
function normalize(markdown: string): string {
    return markdown
        .replace(/\r\n?/g, '\n')
        .split('\n')
        .map((line) => line.replace(/[ \t]+$/, ''))
        .join('\n')
        .replace(/\n{3,}/g, '\n\n')
        .trim();
}

/**
 * Decides whether a markdown body can be edited in the visual mode: it must
 * hold only constructs of the visual schema and survive markdown -> Tiptap
 * JSON -> markdown unchanged. The source mode is always available.
 */
export function canEditVisually(markdown: string): MarkdownGuardResult {
    const manager = markdownManager();

    try {
        const tokens = manager.instance.lexer(
            markdown,
        ) as unknown as MarkdownToken[];
        const unsupported = findUnsupported(tokens);

        if (unsupported !== null) {
            return { ok: false, reason: unsupported };
        }

        const serialized = manager.serialize(manager.parse(markdown));

        return normalize(serialized) === normalize(markdown)
            ? { ok: true }
            : { ok: false, reason: 'roundtrip' };
    } catch {
        return { ok: false, reason: 'roundtrip' };
    }
}
