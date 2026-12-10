import { mergeAttributes, Node } from '@tiptap/core';

const MEDIA_IMAGE_HREF = /^media:(\d+)$/;

/** DAM id of `media:<id>`, or null for any other address. */
export function mediaIdFromHref(href: string): number | null {
    const match = MEDIA_IMAGE_HREF.exec(href.trim());

    return match ? Number(match[1]) : null;
}

/** Markdown address of a DAM image: `media:<id>`. */
export function mediaImageHref(mediaId: number): string {
    return `media:${mediaId}`;
}

/** Keeps alt text inside `![...](...)` without ending the label early. */
function escapeAlt(alt: string): string {
    return alt
        .replace(/\\/g, '\\\\')
        .replace(/\[/g, '\\[')
        .replace(/\]/g, '\\]')
        .replace(/\r?\n/g, ' ');
}

type MediaImageOptions = {
    /** Resolves the editor-only preview URL of a media id. */
    previewUrl: (mediaId: number) => string;
};

/**
 * Block image referencing a DAM asset. Only `mediaId`, `alt` and, in rich
 * text, an optional `caption` are stored; the preview `src` exists in the editor DOM only. HTML is parsed back only
 * from `img[data-media-id]` (copy/paste inside the editor); the server
 * accepts ids of clean DAM images only.
 *
 * The markdown hooks keep the stored form `![alt](media:<id>)` for the
 * markdown editor and the round-trip guard; an address that is not a DAM
 * reference is left without an id, so the guard can refuse it.
 */
export const MediaImage = Node.create<MediaImageOptions>({
    name: 'image',
    group: 'block',
    atom: true,
    draggable: true,
    selectable: true,

    addOptions() {
        return { previewUrl: () => '' };
    },

    addAttributes() {
        return {
            mediaId: {
                default: null,
                parseHTML: (element) => {
                    const id = Number(element.getAttribute('data-media-id'));
                    return Number.isInteger(id) && id > 0 ? id : null;
                },
                renderHTML: (attributes) => ({
                    'data-media-id': String(attributes.mediaId),
                }),
            },
            alt: {
                default: '',
                parseHTML: (element) => element.getAttribute('alt') ?? '',
                renderHTML: (attributes) => ({
                    alt:
                        typeof attributes.alt === 'string'
                            ? attributes.alt
                            : '',
                }),
            },
            caption: {
                default: '',
                parseHTML: (element) =>
                    element.getAttribute('data-caption') ?? '',
                renderHTML: (attributes) =>
                    attributes.caption
                        ? { 'data-caption': String(attributes.caption) }
                        : {},
            },
        };
    },

    parseHTML() {
        return [{ tag: 'img[data-media-id]' }];
    },

    renderHTML({ node, HTMLAttributes }) {
        const mediaId = node.attrs.mediaId as number | null;

        const image = [
            'img',
            mergeAttributes(HTMLAttributes, {
                src: mediaId ? this.options.previewUrl(mediaId) : '',
                loading: 'lazy',
                decoding: 'async',
                draggable: 'false',
            }),
        ] as const;
        const caption = String(node.attrs.caption ?? '');

        return caption
            ? ['figure', {}, image, ['figcaption', {}, caption]]
            : image;
    },

    parseMarkdown(token) {
        const href = typeof token.href === 'string' ? token.href : '';

        return {
            type: this.name,
            attrs: {
                mediaId: mediaIdFromHref(href),
                alt: typeof token.text === 'string' ? token.text : '',
            },
        };
    },

    renderMarkdown(node) {
        const mediaId = node.attrs?.mediaId;
        const alt = typeof node.attrs?.alt === 'string' ? node.attrs.alt : '';
        const href = typeof mediaId === 'number' ? mediaImageHref(mediaId) : '';

        return `![${escapeAlt(alt)}](${href})`;
    },
});
