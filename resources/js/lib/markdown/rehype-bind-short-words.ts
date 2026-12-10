import { bindShortWords } from '@/design-system/primitives/short-words';

type Node = {
    type?: string;
    tagName?: string;
    value?: string;
    children?: Node[];
};

const SKIPPED = new Set(['code', 'pre', 'kbd', 'samp']);

function walk(node: Node): void {
    if (node.type === 'element' && SKIPPED.has(node.tagName ?? '')) {
        return;
    }

    if (node.type === 'text' && typeof node.value === 'string') {
        node.value = bindShortWords(node.value);
    }

    node.children?.forEach(walk);
}

/**
 * Bind one-letter words to the next word in rendered prose (see
 * `bindShortWords`); code is left untouched.
 */
export function rehypeBindShortWords() {
    return (tree: unknown): void => {
        walk(tree as Node);
    };
}
