import { Fragment } from 'react';
import '../../../css/rich-text-blocks.css';
import { parseVideoUrl, type VideoReference } from '@/lib/markdown/video-url';
import { richTextTypography } from './rich-text-typography';
import { VideoEmbed } from './video-embed';

export type RichTextContentProps = {
    /**
     * Trusted HTML produced and sanitised on the server from the allowlisted
     * rich text schema (tiptap-php). Never pass user-supplied or client-built
     * HTML here.
     */
    html: string;
    className?: never;
    style?: never;
};

/** The exact video markup of `RichTextRenderer`; top-level blocks only. */
const VIDEO_BLOCK =
    /<div data-video="(youtube|vimeo)" data-video-id="([A-Za-z0-9_-]+)"><a [^>]*>[^<]*<\/a><\/div>/g;

type Part = { html: string } | { video: VideoReference };

function splitVideos(html: string): Part[] {
    const parts: Part[] = [];
    let start = 0;

    for (const match of html.matchAll(VIDEO_BLOCK)) {
        const video = parseVideoUrl(
            match[1] === 'vimeo'
                ? `https://vimeo.com/${match[2]}`
                : `https://www.youtube.com/watch?v=${match[2]}`,
        );

        if (!video) {
            continue;
        }

        parts.push({ html: html.slice(start, match.index) }, { video });
        start = match.index + match[0].length;
    }

    parts.push({ html: html.slice(start) });

    return parts.filter((part) => !('html' in part) || part.html !== '');
}

/**
 * Renders server-sanitised rich text with the DS content typography
 * (headings, lists, quotes, inline code, links, blocks). Videos become the
 * click-to-load `VideoEmbed`. The only place in the design system that
 * injects HTML.
 */
export function RichTextContent({ html }: RichTextContentProps) {
    const parts = splitVideos(html);

    if (parts.every((part) => 'html' in part)) {
        return (
            <div
                className={richTextTypography}
                dangerouslySetInnerHTML={{ __html: html }}
            />
        );
    }

    return (
        <div className="flex flex-col gap-4">
            {parts.map((part, index) => (
                <Fragment key={index}>
                    {'video' in part ? (
                        <VideoEmbed {...part.video} />
                    ) : (
                        <div
                            className={richTextTypography}
                            dangerouslySetInnerHTML={{ __html: part.html }}
                        />
                    )}
                </Fragment>
            ))}
        </div>
    );
}
