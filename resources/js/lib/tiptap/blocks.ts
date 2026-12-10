import {
    Extension,
    mergeAttributes,
    Node,
    type JSONContent,
} from '@tiptap/core';
import { NodeSelection } from '@tiptap/pm/state';
import { parseVideoUrl, type VideoReference } from '@/lib/markdown/video-url';

/**
 * Layout blocks of the rich text schema. They belong to the `docBlock` group,
 * which only the document accepts, so they can never be nested in a quote,
 * list or table cell — the same rule the server enforces.
 */

export type CalloutTone = 'info' | 'warning';

function toTone(value: unknown): CalloutTone {
    return value === 'warning' ? 'warning' : 'info';
}

declare module '@tiptap/core' {
    interface Commands<ReturnType> {
        insertBlock: {
            /** Insert a block, after the selected one instead of over it. */
            insertBlock: (content: JSONContent) => ReturnType;
        };
        callout: {
            /** Wrap in a callout, change its tone, or unwrap the active one. */
            toggleCallout: (tone: CalloutTone) => ReturnType;
        };
        gallery: {
            /** Append to the gallery around the selection, or start one. */
            addGalleryImage: (image: {
                mediaId: number;
                alt: string;
            }) => ReturnType;
        };
    }
}

/**
 * An inserted image, button or video stays selected, so a plain
 * `insertContent` would replace it with the next one.
 */
const InsertBlock = Extension.create({
    name: 'insertBlock',

    addCommands() {
        return {
            insertBlock:
                (content) =>
                ({ state, commands }) =>
                    state.selection instanceof NodeSelection
                        ? commands.insertContentAt(state.selection.to, content)
                        : commands.insertContent(content),
        };
    },
});

export const Callout = Node.create({
    name: 'callout',
    group: 'docBlock',
    content: '(paragraph | bulletList | orderedList)+',
    defining: true,

    addAttributes() {
        return {
            tone: {
                default: 'info',
                parseHTML: (element) =>
                    toTone(element.getAttribute('data-callout')),
                renderHTML: (attributes) => ({
                    'data-callout': toTone(attributes.tone),
                }),
            },
        };
    },

    parseHTML() {
        return [{ tag: 'div[data-callout]' }];
    },

    renderHTML({ HTMLAttributes }) {
        return ['div', HTMLAttributes, 0];
    },

    addCommands() {
        return {
            toggleCallout:
                (tone) =>
                ({ editor, commands }) => {
                    if (editor.isActive(this.name, { tone })) {
                        return commands.lift(this.name);
                    }

                    return editor.isActive(this.name)
                        ? commands.updateAttributes(this.name, { tone })
                        : commands.wrapIn(this.name, { tone });
                },
        };
    },
});

export const Gallery = Node.create({
    name: 'gallery',
    group: 'docBlock',
    content: 'image+',

    parseHTML() {
        return [{ tag: 'div[data-gallery]' }];
    },

    renderHTML({ HTMLAttributes }) {
        return [
            'div',
            mergeAttributes(HTMLAttributes, { 'data-gallery': 'true' }),
            0,
        ];
    },

    addCommands() {
        return {
            addGalleryImage:
                (image) =>
                ({ state, chain }) => {
                    const node = { type: 'image', attrs: image };
                    const { $from } = state.selection;

                    if ($from.parent.type.name !== this.name) {
                        return (
                            chain()
                                .insertBlock({
                                    type: this.name,
                                    content: [node],
                                })
                                // Select the new image, so the next one joins it.
                                .command(({ tr, commands }) => {
                                    let position: number | null = null;
                                    tr.doc.descendants((child, at) => {
                                        if (
                                            child.type.name === 'image' &&
                                            child.attrs.mediaId ===
                                                image.mediaId &&
                                            tr.doc.resolve(at).parent.type
                                                .name === this.name &&
                                            at <= tr.selection.to
                                        ) {
                                            position = at;
                                        }
                                    });

                                    return position === null
                                        ? true
                                        : commands.setNodeSelection(position);
                                })
                                .run()
                        );
                    }

                    const end = $from.end();

                    return chain()
                        .insertContentAt(end, node)
                        .setNodeSelection(end)
                        .run();
                },
        };
    },
});

export const CtaButton = Node.create({
    name: 'ctaButton',
    group: 'docBlock',
    atom: true,
    draggable: true,
    selectable: true,

    addAttributes() {
        return {
            href: {
                default: '',
                parseHTML: (element) => element.getAttribute('data-href') ?? '',
                renderHTML: (attributes) => ({
                    'data-href': String(attributes.href),
                }),
            },
            label: {
                default: '',
                parseHTML: (element) => element.textContent ?? '',
                renderHTML: () => ({}),
            },
        };
    },

    parseHTML() {
        return [{ tag: 'div[data-button]' }];
    },

    // A span, not a link: the editor must not navigate on click.
    renderHTML({ node, HTMLAttributes }) {
        return [
            'div',
            mergeAttributes(HTMLAttributes, { 'data-button': 'true' }),
            ['span', {}, String(node.attrs.label)],
        ];
    },
});

function videoUrl({ provider, videoId }: VideoReference): string {
    return provider === 'vimeo'
        ? `https://vimeo.com/${videoId}`
        : `https://www.youtube.com/watch?v=${videoId}`;
}

export const Video = Node.create({
    name: 'video',
    group: 'docBlock',
    atom: true,
    draggable: true,
    selectable: true,

    addAttributes() {
        return {
            provider: {
                default: 'youtube',
                parseHTML: (element) => element.getAttribute('data-video'),
                renderHTML: (attributes) => ({
                    'data-video': String(attributes.provider),
                }),
            },
            videoId: {
                default: '',
                parseHTML: (element) => element.getAttribute('data-video-id'),
                renderHTML: (attributes) => ({
                    'data-video-id': String(attributes.videoId),
                }),
            },
        };
    },

    parseHTML() {
        return [
            {
                tag: 'div[data-video]',
                getAttrs: (element) => {
                    const reference = parseVideoUrl(
                        videoUrl({
                            provider:
                                element.getAttribute('data-video') === 'vimeo'
                                    ? 'vimeo'
                                    : 'youtube',
                            videoId:
                                element.getAttribute('data-video-id') ?? '',
                        }),
                    );

                    return reference ?? false;
                },
            },
        ];
    },

    // The editor shows the address; the player appears on the public page.
    renderHTML({ node, HTMLAttributes }) {
        return ['div', HTMLAttributes, videoUrl(node.attrs as VideoReference)];
    },
});

export const richTextBlockExtensions = [
    InsertBlock,
    Callout,
    Gallery,
    CtaButton,
    Video,
];
