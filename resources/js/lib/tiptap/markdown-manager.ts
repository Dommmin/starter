import { MarkdownManager } from '@tiptap/markdown';
import { createMarkdownExtensions } from './extensions';

let instance: MarkdownManager | null = null;

/**
 * Markdown parser and serialiser for the visual schema, shared by the guard
 * and the editor. It works on Tiptap JSON without an editor, so the round
 * trip can be checked before the editor is ever mounted.
 */
export function markdownManager(): MarkdownManager {
    instance ??= new MarkdownManager({
        extensions: createMarkdownExtensions(() => ''),
    });

    return instance;
}
