/**
 * Editing helpers of the markdown source: what a toolbar button, Enter or Tab
 * does to the text. Pure functions; the field applies the result to its
 * textarea.
 */

export type MarkdownSelection = {
    value: string;
    start: number;
    end: number;
};

/** Replace `from`–`to` with `insert`, then select `start`–`end`. */
export type MarkdownEdit = {
    from: number;
    to: number;
    insert: string;
    start: number;
    end: number;
};

export type MarkdownCommand =
    | 'heading2'
    | 'heading3'
    | 'heading4'
    | 'bold'
    | 'italic'
    | 'strike'
    | 'code'
    | 'codeBlock'
    | 'bulletList'
    | 'orderedList'
    | 'taskList'
    | 'blockquote'
    | 'horizontalRule'
    | 'table'
    | 'link';

const WRAPPERS = { bold: '**', italic: '_', strike: '~~', code: '`' } as const;

/** Any block prefix, so switching the kind replaces it. */
const BLOCK_PREFIX = /^(#{1,6} |[-*+] \[[ xX]\] |[-*+] |\d+\. |> )/;

type LineCommand =
    | 'heading2'
    | 'heading3'
    | 'heading4'
    | 'bulletList'
    | 'orderedList'
    | 'taskList'
    | 'blockquote';

const LINE_COMMANDS: Record<
    LineCommand,
    { matches: RegExp; prefix: (index: number) => string }
> = {
    heading2: { matches: /^## /, prefix: () => '## ' },
    heading3: { matches: /^### /, prefix: () => '### ' },
    heading4: { matches: /^#### /, prefix: () => '#### ' },
    bulletList: { matches: /^[-*+] (?!\[[ xX]\] )/, prefix: () => '- ' },
    orderedList: { matches: /^\d+\. /, prefix: (index) => `${index + 1}. ` },
    taskList: { matches: /^[-*+] \[[ xX]\] /, prefix: () => '- [ ] ' },
    blockquote: { matches: /^> /, prefix: () => '> ' },
};

const TABLE = '| Kolumna 1 | Kolumna 2 |\n| --- | --- |\n|  |  |';

function lineRange({ value, start, end }: MarkdownSelection) {
    const from = value.lastIndexOf('\n', start - 1) + 1;
    // A selection ending right after a line break does not take the next line.
    const last = end > start && value[end - 1] === '\n' ? end - 1 : end;
    const next = value.indexOf('\n', last);

    return {
        from: start === 0 ? 0 : from,
        to: next === -1 ? value.length : next,
    };
}

function inCodeBlock(value: string, position: number): boolean {
    const fences = value.slice(0, position).match(/^ {0,3}(```|~~~)/gm);

    return (fences?.length ?? 0) % 2 === 1;
}

function wrap(selection: MarkdownSelection, mark: string): MarkdownEdit {
    const { value, start, end } = selection;
    const selected = value.slice(start, end);
    const wrapped =
        value.slice(start - mark.length, start) === mark &&
        value.slice(end, end + mark.length) === mark;

    if (wrapped) {
        return {
            from: start - mark.length,
            to: end + mark.length,
            insert: selected,
            start: start - mark.length,
            end: end - mark.length,
        };
    }

    return {
        from: start,
        to: end,
        insert: `${mark}${selected}${mark}`,
        start: start + mark.length,
        end: end + mark.length,
    };
}

function toggleLines(
    selection: MarkdownSelection,
    command: LineCommand,
): MarkdownEdit {
    const { matches, prefix } = LINE_COMMANDS[command];
    const { from, to } = lineRange(selection);
    const lines = selection.value.slice(from, to).split('\n');
    const remove = lines.every((line) => matches.test(line));
    const insert = lines
        .map((line, index) => {
            const bare = line.replace(BLOCK_PREFIX, '');

            return remove ? bare : `${prefix(index)}${bare}`;
        })
        .join('\n');
    const end = from + insert.length;

    return {
        from,
        to,
        insert,
        start: selection.start === selection.end ? end : from,
        end,
    };
}

/** A block of its own: separated by blank lines from what surrounds it. */
function block(
    selection: MarkdownSelection,
    body: string,
    select: { offset: number; length: number } | null,
): MarkdownEdit {
    const { value, start, end } = selection;
    const before = value.slice(0, start);
    const after = value.slice(end);
    const lead =
        before === '' || before.endsWith('\n\n')
            ? ''
            : before.endsWith('\n')
              ? '\n'
              : '\n\n';
    const trail = after.startsWith('\n\n')
        ? ''
        : after.startsWith('\n')
          ? '\n'
          : '\n\n';
    const insert = `${lead}${body}${trail}`;
    const anchor = select
        ? start + lead.length + select.offset
        : start + insert.length;

    return {
        from: start,
        to: end,
        insert,
        start: anchor,
        end: anchor + (select?.length ?? 0),
    };
}

export function applyCommand(
    command: MarkdownCommand,
    selection: MarkdownSelection,
): MarkdownEdit {
    const selected = selection.value.slice(selection.start, selection.end);

    switch (command) {
        case 'bold':
        case 'italic':
        case 'strike':
        case 'code':
            return wrap(selection, WRAPPERS[command]);
        case 'codeBlock':
            return block(selection, `\`\`\`\n${selected}\n\`\`\``, {
                offset: 4,
                length: selected.length,
            });
        case 'horizontalRule':
            return block({ ...selection, start: selection.end }, '---', null);
        case 'table':
            return block({ ...selection, start: selection.end }, TABLE, {
                offset: 2,
                length: 'Kolumna 1'.length,
            });
        case 'link': {
            const insert = `[${selected}](https://)`;
            const address = selection.start + selected.length + 3;

            return {
                from: selection.start,
                to: selection.end,
                insert,
                start: address,
                end: address + 'https://'.length,
            };
        }
        default:
            return toggleLines(selection, command);
    }
}

/** Inserts text at the selection, leaving the caret after it. */
export function insertText(
    selection: MarkdownSelection,
    insert: string,
): MarkdownEdit {
    const caret = selection.start + insert.length;

    return {
        from: selection.start,
        to: selection.end,
        insert,
        start: caret,
        end: caret,
    };
}

/**
 * Enter inside a list or quote: starts the next item, or ends the list when
 * the item is empty. `null` leaves the key to the browser.
 */
export function continueList(
    selection: MarkdownSelection,
): MarkdownEdit | null {
    const { value, start, end } = selection;

    if (start !== end || inCodeBlock(value, start)) {
        return null;
    }

    const from = value.lastIndexOf('\n', start - 1) + 1;
    const line = value.slice(start === 0 ? 0 : from, start);
    const match = /^(\s*)([-*+] \[[ xX]\] |[-*+] |(\d+)\. |> )(.*)$/.exec(line);

    if (!match) {
        return null;
    }

    const [, indent = '', marker = '', number, content = ''] = match;

    if (content.trim() === '') {
        return { from, to: start, insert: '', start: from, end: from };
    }

    const next = number
        ? `${Number(number) + 1}. `
        : marker.replace(/\[[xX]\]/, '[ ]');

    return insertText(selection, `\n${indent}${next}`);
}

/**
 * Tab and Shift+Tab on list items and in code blocks. Elsewhere `null`, so Tab
 * keeps moving the focus and the textarea is not a keyboard trap.
 */
export function indentLines(
    selection: MarkdownSelection,
    outdent: boolean,
): MarkdownEdit | null {
    const { from, to } = lineRange(selection);
    const lines = selection.value.slice(from, to).split('\n');
    const isList = lines.some((line) => /^\s*([-*+]|\d+\.) /.test(line));

    if (!isList && !inCodeBlock(selection.value, from)) {
        return null;
    }

    const changed = lines.map((line) =>
        outdent ? line.replace(/^ {1,2}/, '') : `  ${line}`,
    );
    const insert = changed.join('\n');
    const first = (changed[0]?.length ?? 0) - (lines[0]?.length ?? 0);
    const total = insert.length - (to - from);

    return {
        from,
        to,
        insert,
        start: Math.max(from, selection.start + first),
        end: Math.max(from, selection.end + total),
    };
}
