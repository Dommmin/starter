import { describe, expect, it } from 'vite-plus/test';
import {
    applyCommand,
    continueList,
    indentLines,
    type MarkdownEdit,
    type MarkdownSelection,
} from './editing';

/** `a ⟨b⟩ c` is the text `a b c` with `b` selected; `a |c` is a caret. */
function from(marked: string): MarkdownSelection {
    const caret = marked.indexOf('|');

    if (caret !== -1 && !marked.includes('⟨')) {
        return { value: marked.replace('|', ''), start: caret, end: caret };
    }

    const start = marked.indexOf('⟨');
    const end = marked.indexOf('⟩') - 1;

    return { value: marked.replace('⟨', '').replace('⟩', ''), start, end };
}

function result(
    selection: MarkdownSelection,
    edit: MarkdownEdit | null,
): string {
    if (!edit) {
        throw new Error('Expected an edit.');
    }

    const value =
        selection.value.slice(0, edit.from) +
        edit.insert +
        selection.value.slice(edit.to);

    return edit.start === edit.end
        ? `${value.slice(0, edit.start)}|${value.slice(edit.start)}`
        : `${value.slice(0, edit.start)}⟨${value.slice(edit.start, edit.end)}⟩${value.slice(edit.end)}`;
}

function run(marked: string, command: Parameters<typeof applyCommand>[0]) {
    const selection = from(marked);

    return result(selection, applyCommand(command, selection));
}

describe('applyCommand', () => {
    it('wraps the selection and unwraps it on the second use', () => {
        expect(run('a ⟨b⟩ c', 'bold')).toBe('a **⟨b⟩** c');
        expect(run('a **⟨b⟩** c', 'bold')).toBe('a ⟨b⟩ c');
        expect(run('⟨b⟩', 'italic')).toBe('_⟨b⟩_');
        expect(run('⟨b⟩', 'strike')).toBe('~~⟨b⟩~~');
        expect(run('⟨b⟩', 'code')).toBe('`⟨b⟩`');
    });

    it('puts the caret between the marks when nothing is selected', () => {
        expect(run('a |', 'bold')).toBe('a **|**');
    });

    it('prefixes every selected line and removes the prefix again', () => {
        expect(run('⟨jeden\ndwa⟩', 'bulletList')).toBe('⟨- jeden\n- dwa⟩');
        expect(run('⟨- jeden\n- dwa⟩', 'bulletList')).toBe('⟨jeden\ndwa⟩');
        expect(run('⟨jeden\ndwa⟩', 'orderedList')).toBe('⟨1. jeden\n2. dwa⟩');
        expect(run('cy|tat', 'blockquote')).toBe('> cytat|');
        expect(run('zadanie|', 'taskList')).toBe('- [ ] zadanie|');
    });

    it('replaces another block prefix instead of stacking it', () => {
        expect(run('## Tytuł|', 'heading3')).toBe('### Tytuł|');
        expect(run('## Tytuł|', 'heading2')).toBe('Tytuł|');
        expect(run('- punkt|', 'orderedList')).toBe('1. punkt|');
    });

    it('selects the address of a new link', () => {
        expect(run('zobacz ⟨tutaj⟩', 'link')).toBe(
            'zobacz [tutaj](⟨https://⟩)',
        );
    });

    it('inserts blocks on their own lines', () => {
        expect(run('tekst|', 'horizontalRule')).toBe('tekst\n\n---\n\n|');
        expect(run('⟨echo 1⟩', 'codeBlock')).toBe('```\n⟨echo 1⟩\n```\n\n');
        expect(run('|', 'table')).toContain('| --- | --- |');
    });
});

describe('continueList', () => {
    function enter(marked: string) {
        const selection = from(marked);

        return result(selection, continueList(selection));
    }

    it('starts the next item, counting up in a numbered list', () => {
        expect(enter('- a|')).toBe('- a\n- |');
        expect(enter('  3. a|')).toBe('  3. a\n  4. |');
        expect(enter('- [x] a|')).toBe('- [x] a\n- [ ] |');
        expect(enter('> a|')).toBe('> a\n> |');
    });

    it('ends the list on an empty item', () => {
        expect(enter('- a\n- |')).toBe('- a\n|');
    });

    it('leaves plain text and code blocks to the browser', () => {
        expect(continueList(from('tekst|'))).toBeNull();
        expect(continueList(from('```\n- a|'))).toBeNull();
    });
});

describe('indentLines', () => {
    function tab(marked: string, outdent = false) {
        const selection = from(marked);

        return result(selection, indentLines(selection, outdent));
    }

    it('indents and outdents list items and code', () => {
        expect(tab('- a|')).toBe('  - a|');
        expect(tab('  - a|', true)).toBe('- a|');
        expect(tab('```\nx|')).toBe('```\n  x|');
    });

    it('lets Tab move the focus from plain text', () => {
        expect(indentLines(from('tekst|'), false)).toBeNull();
    });
});
