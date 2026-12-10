import type { AnyExtension } from '@tiptap/core';
import {
    Table,
    TableCell,
    TableHeader,
    TableRow,
} from '@tiptap/extension-table';

/**
 * Cell attributes of the closed schema: spans only. `colwidth` stays in the
 * schema because the table plugin reads it, but it is never rendered and the
 * server drops it; the upstream `align` attribute (an inline style) is left
 * out, alignment lives on the paragraphs inside the cell.
 */
function cellAttributes() {
    return {
        colspan: { default: 1 },
        rowspan: { default: 1 },
        colwidth: { default: null, rendered: false },
    };
}

/**
 * Table nodes of the rich text field: fixed layout without column resizing.
 * The table renders inside a `div[data-table]` scroll container and without
 * the upstream inline `style`/`<colgroup>`, so the editor markup matches the
 * server output and works under a CSP without `unsafe-inline`.
 */
export const richTextTableExtensions: AnyExtension[] = [
    Table.extend({
        // The upstream node view sizes columns with inline styles.
        addNodeView() {
            return null;
        },
        renderHTML({ HTMLAttributes }) {
            return [
                'div',
                { 'data-table': 'true' },
                ['table', HTMLAttributes, ['tbody', 0]],
            ];
        },
    }).configure({ resizable: false }),
    TableRow,
    TableHeader.extend({ addAttributes: cellAttributes }),
    TableCell.extend({ addAttributes: cellAttributes }),
];
