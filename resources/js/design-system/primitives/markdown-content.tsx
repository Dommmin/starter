import bash from 'highlight.js/lib/languages/bash';
import css from 'highlight.js/lib/languages/css';
import javascript from 'highlight.js/lib/languages/javascript';
import json from 'highlight.js/lib/languages/json';
import markdown from 'highlight.js/lib/languages/markdown';
import php from 'highlight.js/lib/languages/php';
import python from 'highlight.js/lib/languages/python';
import sql from 'highlight.js/lib/languages/sql';
import typescript from 'highlight.js/lib/languages/typescript';
import xml from 'highlight.js/lib/languages/xml';
import yaml from 'highlight.js/lib/languages/yaml';
import type { Components } from 'react-markdown';
import ReactMarkdown from 'react-markdown';
import rehypeAutolinkHeadings from 'rehype-autolink-headings';
import rehypeHighlight from 'rehype-highlight';
import rehypeSanitize from 'rehype-sanitize';
import rehypeSlug from 'rehype-slug';
import remarkGfm from 'remark-gfm';
import { rehypeBindShortWords } from '@/lib/markdown/rehype-bind-short-words';
import { rehypeNormalizeHeadingIds } from '@/lib/markdown/rehype-normalize-heading-ids';
import { remarkHeadingId } from '@/lib/markdown/remark-heading-id';
import { remarkMediaImage } from '@/lib/markdown/remark-media-image';
import { parseVideoUrl } from '@/lib/markdown/video-url';
import { Gallery } from './gallery';
import {
    MarkdownCodeBlock,
    type MarkdownCodeBlockLabels,
} from './markdown-code-block';
import { MarkdownMediaImage, type MarkdownMedia } from './markdown-media-image';
import { markdownSanitizeSchema } from './markdown-sanitize-schema';
import { markdownTypography } from './markdown-typography';
import { VideoEmbed } from './video-embed';

/**
 * Languages highlighted in fenced code blocks. A narrow set on purpose: the
 * public bundle carries them all, and a language nobody writes is bytes on
 * every page.
 */
const languages = {
    bash,
    css,
    javascript,
    json,
    markdown,
    php,
    python,
    sql,
    typescript,
    xml,
    yaml,
};

type HastNode = {
    type: string;
    tagName?: string;
    value?: string;
    properties?: Record<string, unknown>;
    children?: HastNode[];
};

/**
 * A paragraph that holds only a bare YouTube or Vimeo address (the link text
 * equals the address) becomes an embed; a labelled link stays a link.
 */
function videoOf(node: HastNode | undefined) {
    const [only, ...rest] = node?.children ?? [];
    const href = only?.properties?.href;
    const text = only?.children?.map((child) => child.value ?? '').join('');

    if (rest.length > 0 || only?.tagName !== 'a' || typeof href !== 'string') {
        return null;
    }

    return text === href ? parseVideoUrl(href) : null;
}

/**
 * A paragraph made only of two or more DAM images (and the line breaks
 * between them) becomes a gallery; one image stays a plain figure.
 */
function galleryOf(
    node: HastNode | undefined,
    media: Record<string, MarkdownMedia>,
) {
    const children = (node?.children ?? []).filter(
        (child) =>
            !(child.type === 'text' && (child.value ?? '').trim() === ''),
    );
    const images = children.filter((child) => child.tagName === 'img');

    if (images.length < 2 || images.length !== children.length) {
        return null;
    }

    const items = images.flatMap((image) => {
        const id = image.properties?.dataMediaId;
        const found = typeof id === 'string' ? media[id] : undefined;

        const alt = image.properties?.alt;

        return found
            ? [{ image: found, alt: typeof alt === 'string' ? alt : '' }]
            : [];
    });

    return items.length >= 2 ? items : null;
}

export type MarkdownContentProps = {
    /** Markdown source as stored; never HTML, never trusted. */
    markdown: string;
    /** DAM images of the body, keyed by asset id. */
    media?: Record<string, MarkdownMedia>;
    /** Translated labels of the code block toolbar. */
    labels: MarkdownCodeBlockLabels;
    className?: never;
    style?: never;
};

/**
 * Renders markdown on the server and on the client with the same pipeline:
 * remark (`gfm`, heading ids, DAM images) → rehype (slugs, cleaned ids,
 * heading anchors, highlighting) → `rehype-sanitize`. Raw HTML in the source
 * is ignored, links keep only http(s) and mailto, and images come from the
 * DAM map instead of an address.
 */
export function MarkdownContent({
    markdown,
    media = {},
    labels,
}: MarkdownContentProps) {
    const components: Components = {
        img: ({ node, alt }) => (
            <MarkdownMediaImage
                mediaId={
                    typeof node?.properties?.dataMediaId === 'string'
                        ? node.properties.dataMediaId
                        : undefined
                }
                alt={alt}
                media={media}
            />
        ),
        p: ({ node, children }) => {
            const video = videoOf(node);

            if (video) {
                return (
                    <VideoEmbed
                        provider={video.provider}
                        videoId={video.videoId}
                    />
                );
            }

            const gallery = galleryOf(node, media);

            return gallery ? <Gallery items={gallery} /> : <p>{children}</p>;
        },
        pre: ({ node: _node, ...props }) => (
            <MarkdownCodeBlock {...props} labels={labels} />
        ),
        table: ({ node: _tableNode, ...props }) => (
            <div className="overflow-x-auto">
                <table {...props} />
            </div>
        ),
    };

    return (
        <div className={markdownTypography}>
            <ReactMarkdown
                remarkPlugins={[remarkGfm, remarkHeadingId, remarkMediaImage]}
                rehypePlugins={[
                    rehypeSlug,
                    rehypeNormalizeHeadingIds,
                    [
                        rehypeAutolinkHeadings,
                        {
                            behavior: 'wrap',
                            properties: { className: 'heading-anchor' },
                        },
                    ],
                    [rehypeHighlight, { languages, detect: false }],
                    [rehypeSanitize, markdownSanitizeSchema],
                    rehypeBindShortWords,
                ]}
                components={components}
            >
                {markdown}
            </ReactMarkdown>
        </div>
    );
}
