import { visit } from 'unist-util-visit';

const HEADING_ID_PATTERN = /\s*\{#([A-Za-z0-9_-]+)\}\s*$/;

/**
 * Consume a trailing `{#custom-id}` marker on a heading and turn it into the
 * rendered heading `id` instead of leaving the literal token visible in the
 * text, so an author can keep a stable anchor when the heading text changes.
 */
export function remarkHeadingId() {
    return (tree: unknown): void => {
        visit(
            tree as never,
            'heading',
            (node: {
                children: Array<{ type: string; value: string }>;
                data?: { id?: string; hProperties?: Record<string, unknown> };
            }) => {
                const lastChild = node.children.at(-1);

                if (!lastChild || lastChild.type !== 'text') {
                    return;
                }

                const match = lastChild.value.match(HEADING_ID_PATTERN);

                if (!match) {
                    return;
                }

                lastChild.value = lastChild.value.replace(
                    HEADING_ID_PATTERN,
                    '',
                );

                node.data = node.data ?? {};
                node.data.id = match[1];
                node.data.hProperties = {
                    ...node.data.hProperties,
                    id: match[1],
                };
            },
        );
    };
}
