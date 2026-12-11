import { Node, type AnyExtension } from '@tiptap/core';
import { StarterKit } from '@tiptap/starter-kit';
import { isAllowedSiteHref } from '@/design-system/primitives/rich-text-document';
import { isAllowedHref } from '@/lib/markdown/allowed-href';
import { richTextBlockExtensions } from './blocks';
import { MediaImage } from './media-image';
import { richTextTableExtensions } from './table';
import { TextAlign } from './text-align';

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

/** The only node that accepts the layout blocks next to ordinary ones. */
const RichTextDocumentNode = Node.create({
    name: 'doc',
    topNode: true,
    content: '(block | docBlock)+',
});

/**
 * Closed schema of the rich text field: paragraph, heading (2-4), bold,
 * italic, underline, strike, code, codeBlock, bulletList, orderedList,
 * listItem, blockquote, hardBreak, horizontalRule, link, table (rows, header
 * and body cells), block `image` (DAM reference), the top-level blocks
 * `callout`, `gallery`, `ctaButton` and `video`, and the `textAlign`
 * attribute of paragraphs and headings. Anything else pasted into the editor
 * is dropped by the schema; the server validates the same allowlist.
 */
export function createRichTextExtensions(
    previewUrl: (mediaId: number) => string,
): AnyExtension[] {
    return [
        RichTextDocumentNode,
        StarterKit.configure({
            document: false,
            heading: { levels: [2, 3, 4] },
            link: { ...link, isAllowedUri: isAllowedSiteHref },
        }),
        ...richTextBlockExtensions,
        TextAlign,
        ...richTextTableExtensions,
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
