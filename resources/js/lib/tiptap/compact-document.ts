import type { JSONContent } from '@tiptap/core';

/** Attributes dropped when they hold the schema default. */
const DEFAULTS: Record<string, unknown> = {
    textAlign: null,
    language: null,
    colwidth: null,
    caption: '',
    colspan: 1,
    rowspan: 1,
};

/**
 * Drops the default-valued attributes that the alignment, code block and
 * table extensions add to every node (`textAlign: null`, `colspan: 1`, ...),
 * so a stored document carries them only where the author set something and
 * documents written before those extensions keep their exact shape.
 */
export function compactDocument<T extends JSONContent>(node: T): T {
    const result: JSONContent = { ...node };

    if (node.attrs) {
        const attrs = Object.fromEntries(
            Object.entries(node.attrs).filter(
                ([key, value]) => !(key in DEFAULTS) || DEFAULTS[key] !== value,
            ),
        );

        if (Object.keys(attrs).length > 0) {
            result.attrs = attrs;
        } else {
            delete result.attrs;
        }
    }

    if (node.content) {
        result.content = node.content.map((child) => compactDocument(child));
    }

    return result as T;
}
