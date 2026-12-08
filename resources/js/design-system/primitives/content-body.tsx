import { MarkdownContent } from './markdown-content';
import type { MarkdownCodeBlockLabels } from './markdown-code-block';
import type { MarkdownMedia } from './markdown-media-image';
import { RichTextContent } from './rich-text-content';

export type ContentBodyProps = {
    /**
     * HTML produced and sanitised on the server from a Tiptap body; null
     * when the body is markdown. Never pass user-supplied HTML here.
     */
    bodyHtml: string | null;
    /** Stored markdown; null or blank for a Tiptap body. */
    bodyMarkdown: string | null;
    /** DAM images of the markdown body, keyed by asset id. */
    bodyMedia?: Record<string, MarkdownMedia>;
    /** Translated labels of the markdown code block toolbar. */
    labels: MarkdownCodeBlockLabels;
    className?: never;
    style?: never;
};

/**
 * Body of a page or an article, rendered by the format it was stored in:
 * markdown through `MarkdownContent`, a Tiptap document through
 * `RichTextContent`. The single place where the public format choice is
 * made.
 */
export function ContentBody({
    bodyHtml,
    bodyMarkdown,
    bodyMedia = {},
    labels,
}: ContentBodyProps) {
    if (bodyMarkdown !== null && bodyMarkdown.trim() !== '') {
        return (
            <MarkdownContent
                markdown={bodyMarkdown}
                media={bodyMedia}
                labels={labels}
            />
        );
    }

    return <RichTextContent html={bodyHtml ?? ''} />;
}
