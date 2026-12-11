import type { RichTextBlockLabels } from '@/design-system/primitives/rich-text-document';

const KEYS = [
    'calloutInfo',
    'calloutWarning',
    'ctaButton',
    'gallery',
    'video',
    'captionLabel',
    'captionHint',
    'buttonDialogTitle',
    'buttonLabel',
    'buttonUrl',
    'buttonUrlHint',
    'buttonInvalid',
    'videoDialogTitle',
    'videoUrl',
    'videoUrlHint',
    'videoInvalid',
    'submit',
    'edit',
    'save',
] as const satisfies readonly (keyof RichTextBlockLabels)[];

type Key = `admin.richText.blocks.${(typeof KEYS)[number]}`;

/** Translated labels of the rich text layout blocks. */
export function richTextBlockLabels(
    t: (key: Key) => string,
): RichTextBlockLabels {
    return Object.fromEntries(
        KEYS.map((key) => [key, t(`admin.richText.blocks.${key}`)]),
    ) as RichTextBlockLabels;
}
