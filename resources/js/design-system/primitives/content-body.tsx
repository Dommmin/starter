import { useEffect, useState } from 'react';
import type { MarkdownCodeBlockLabels } from './markdown-code-block';
import type { MarkdownMedia } from './markdown-media-image';
import { RichTextContent } from './rich-text-content';

type MarkdownRenderer = typeof import('./markdown-content').MarkdownContent;

let markdownRenderer: MarkdownRenderer | null = null;

/**
 * Load the markdown renderer (react-markdown, rehype, highlight.js) ahead of
 * rendering. The page resolver awaits it for a page whose props carry a
 * markdown body, on the server and before hydration, so the body is in the
 * first HTML while pages without markdown never download the renderer.
 */
export async function preloadMarkdownContent(): Promise<void> {
    markdownRenderer ??= (await import('./markdown-content')).MarkdownContent;
}

/**
 * The preloaded renderer, or the one loaded after mount when a markdown body
 * arrives without a page resolve (a partial reload, a showcase).
 */
function useMarkdownRenderer(needed: boolean): MarkdownRenderer | null {
    const [renderer, setRenderer] = useState<MarkdownRenderer | null>(
        () => markdownRenderer,
    );

    useEffect(() => {
        if (!needed || renderer) {
            return;
        }

        let active = true;

        void preloadMarkdownContent().then(() => {
            if (active) {
                setRenderer(() => markdownRenderer);
            }
        });

        return () => {
            active = false;
        };
    }, [needed, renderer]);

    return renderer;
}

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
    const isMarkdown = bodyMarkdown !== null && bodyMarkdown.trim() !== '';
    const Markdown = useMarkdownRenderer(isMarkdown);

    if (isMarkdown) {
        return Markdown ? (
            <Markdown
                markdown={bodyMarkdown}
                media={bodyMedia}
                labels={labels}
            />
        ) : null;
    }

    return <RichTextContent html={bodyHtml ?? ''} />;
}
