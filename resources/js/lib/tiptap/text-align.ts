import { Extension } from '@tiptap/core';

/** Stored alignments; left is the default and is stored as `null`. */
export type TextAlignment = 'center' | 'right';

const ALIGNED_TYPES = ['heading', 'paragraph'];

function toAlignment(value: string | null | undefined): TextAlignment | null {
    return value === 'center' || value === 'right' ? value : null;
}

declare module '@tiptap/core' {
    interface Commands<ReturnType> {
        textAlign: {
            /** Align the selected paragraphs and headings; `null` resets to left. */
            setTextAlign: (alignment: TextAlignment | null) => ReturnType;
        };
    }
}

/**
 * Alignment of paragraphs and headings as a closed `textAlign` attribute
 * (`center`, `right` or `null`). It renders `data-align`, never an inline
 * style, so the markup works under a CSP without `unsafe-inline` and matches
 * what the server renders.
 */
export const TextAlign = Extension.create({
    name: 'textAlign',

    addGlobalAttributes() {
        return [
            {
                types: ALIGNED_TYPES,
                attributes: {
                    textAlign: {
                        default: null,
                        parseHTML: (element) =>
                            toAlignment(element.getAttribute('data-align')) ??
                            toAlignment(element.style.textAlign),
                        renderHTML: (attributes) => {
                            const alignment = toAlignment(
                                attributes.textAlign as string | null,
                            );

                            return alignment ? { 'data-align': alignment } : {};
                        },
                    },
                },
            },
        ];
    },

    addCommands() {
        return {
            setTextAlign:
                (alignment) =>
                ({ commands }) =>
                    ALIGNED_TYPES.map((type) =>
                        commands.updateAttributes(type, {
                            textAlign: alignment,
                        }),
                    ).some(Boolean),
        };
    },
});
