import type { AnyExtension } from '@tiptap/core';
import { StarterKit } from '@tiptap/starter-kit';
import { isAllowedHref } from '@/lib/markdown/allowed-href';
import { MediaImage } from './media-image';

const link = {
    openOnClick: false,
    autolink: true,
    linkOnPaste: true,
    defaultProtocol: 'https',
    protocols: ['mailto'],
    isAllowedUri: (url: string) => isAllowedHref(url),
    HTMLAttributes: {
        rel: 'noopener noreferrer nofollow',
        target: null,
    },
};

/**
 * Closed schema of the rich text field: paragraph, heading (2-4), bold,
 * italic, strike, code, bulletList, orderedList, listItem, blockquote,
 * hardBreak, horizontalRule, link and block `image` (DAM reference). Code
 * blocks and underline are disabled; anything else pasted into the editor is
 * dropped by the schema.
 */
export function createRichTextExtensions(
    previewUrl: (mediaId: number) => string,
): AnyExtension[] {
    return [
        StarterKit.configure({
            codeBlock: false,
            underline: false,
            heading: { levels: [2, 3, 4] },
            link,
        }),
        MediaImage.configure({ previewUrl }),
    ];
}

/**
 * Schema of the visual markdown mode: the rich text schema with code blocks
 * and headings 1-6, because markdown carries both and the source mode would
 * otherwise be the only way to write them. The toolbar still offers h2-h4.
 */
export function createMarkdownExtensions(
    previewUrl: (mediaId: number) => string,
): AnyExtension[] {
    return [
        StarterKit.configure({
            underline: false,
            heading: { levels: [1, 2, 3, 4, 5, 6] },
            link,
        }),
        MediaImage.configure({ previewUrl }),
    ];
}
