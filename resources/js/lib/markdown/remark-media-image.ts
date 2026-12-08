import { SKIP, visit } from 'unist-util-visit';

const MEDIA_URL = /^media:(\d+)$/;

type ImageNode = {
    type: 'image';
    url?: string | null;
    data?: { hProperties?: Record<string, unknown> };
};

type ParentNode = { children: unknown[] };

/**
 * Markdown images are DAM references only. `![alt](media:<id>)` becomes an
 * `img` without `src` that carries `data-media-id`, so the renderer builds
 * the responsive picture from the variants the DAM holds right now. An image
 * with any other address is removed: the server already refuses it on save,
 * this is the second line of defence.
 */
export function remarkMediaImage() {
    return (tree: unknown): void => {
        visit(
            tree as never,
            'image',
            (
                node: ImageNode,
                index: number | undefined,
                parent: ParentNode | undefined,
            ) => {
                const match =
                    typeof node.url === 'string'
                        ? MEDIA_URL.exec(node.url)
                        : null;

                if (match === null) {
                    if (parent && typeof index === 'number') {
                        parent.children.splice(index, 1);

                        return [SKIP, index];
                    }

                    return;
                }

                node.url = '';
                node.data = {
                    ...node.data,
                    hProperties: {
                        ...node.data?.hProperties,
                        dataMediaId: match[1],
                    },
                };
            },
        );
    };
}
