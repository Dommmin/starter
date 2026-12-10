import { act, type ReactNode, useState } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { renderToString } from 'react-dom/server';
import { afterEach, beforeAll, describe, expect, it, vi } from 'vite-plus/test';
import { MarkdownField, type MarkdownFieldProps } from './markdown-field';
import type { RichTextFieldLabels } from './rich-text-document';

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

const richTextLabels: RichTextFieldLabels = {
    toolbar: 'Formatting',
    heading2: 'Heading 2',
    heading3: 'Heading 3',
    heading4: 'Heading 4',
    bold: 'Bold',
    italic: 'Italic',
    underline: 'Underline',
    strike: 'Strikethrough',
    code: 'Inline code',
    codeBlock: 'Code block',
    alignLeft: 'Align left',
    alignCenter: 'Align center',
    alignRight: 'Align right',
    bulletList: 'Bulleted list',
    orderedList: 'Numbered list',
    blockquote: 'Quote',
    horizontalRule: 'Divider',
    table: 'Insert table',
    tableAddRow: 'Add row below',
    tableAddColumn: 'Add column to the right',
    tableDeleteRow: 'Delete row',
    tableDeleteColumn: 'Delete column',
    tableToggleHeader: 'Toggle header row',
    tableDelete: 'Delete table',
    link: 'Add link',
    unlink: 'Remove link',
    linkDialogTitle: 'Link',
    linkUrlLabel: 'URL',
    linkUrlHint: 'http, https or mailto',
    linkSubmit: 'Apply',
    linkCancel: 'Cancel',
    linkClose: 'Close',
    linkInvalid: 'Enter a valid address.',
};

const labels: MarkdownFieldProps['labels'] = {
    ...richTextLabels,
    mode: 'Editing mode',
    visual: 'Visual',
    source: 'Source',
    preview: 'Preview',
    blocked: {
        table: 'Table is not supported.',
        html: 'Raw HTML is not supported.',
        footnote: 'Footnotes are not supported.',
        link: 'Link is not supported.',
        image: 'Image by URL is not supported.',
        roundtrip: 'The visual editor would rewrite this body.',
    },
    copy: 'Copy code',
    copied: 'Copied',
};

const BODY = '## O nas\n\nTekst **pogrubiony**.';
const TABLE = '| a | b |\n| --- | --- |\n| 1 | 2 |';

const mountedRoots: Root[] = [];

function props(
    overrides: Partial<MarkdownFieldProps> = {},
): MarkdownFieldProps {
    return {
        id: 'body',
        name: 'body',
        label: 'Body',
        value: BODY,
        onChange: () => {},
        labels,
        ...overrides,
    };
}

async function render(node: ReactNode): Promise<HTMLElement> {
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    mountedRoots.push(root);

    await act(async () => {
        root.render(node);
    });

    return container;
}

/** The field as a screen uses it: the edited source comes back as value. */
function Controlled({
    initial,
    onChange,
}: {
    initial: string;
    onChange: (value: string) => void;
}) {
    const [value, setValue] = useState(initial);

    return (
        <MarkdownField
            {...props({
                value,
                onChange: (next) => {
                    setValue(next);
                    onChange(next);
                },
            })}
        />
    );
}

/** Waits for the guard chunk, the debounce or the lazy editor to settle. */
async function waitFor(condition: () => boolean): Promise<void> {
    for (let attempt = 0; attempt < 100; attempt++) {
        if (condition()) {
            return;
        }

        await act(async () => {
            await new Promise((resolve) => setTimeout(resolve, 10));
        });
    }

    throw new Error('The field did not reach the expected state.');
}

/** The visual and the source button of the mode switch. */
function modeButtons(container: HTMLElement): HTMLButtonElement[] {
    return Array.from(
        container.querySelectorAll<HTMLButtonElement>(
            '[role="group"] button[aria-pressed]',
        ),
    );
}

beforeAll(async () => {
    // Warm the lazily imported chunks so the tests measure the field, not the
    // cold module transform of the first dynamic import.
    await Promise.all([
        import('./markdown-editor'),
        import('@/lib/markdown/markdown-guard'),
    ]);
}, 30_000);

afterEach(async () => {
    await act(async () => {
        mountedRoots.splice(0).forEach((root) => root.unmount());
    });
    document.body.replaceChildren();
});

describe('MarkdownField', () => {
    it('renders the source mode during SSR', () => {
        const html = renderToString(<MarkdownField {...props()} />);

        expect(html).toContain('<textarea');
        expect(html).toContain('Body');
        expect(html).not.toContain('contenteditable');
    });

    it('opens in the visual mode when the guard passes', async () => {
        const container = await render(<MarkdownField {...props()} />);
        await waitFor(
            () => container.querySelector('[role="textbox"]') !== null,
        );

        expect(modeButtons(container)[0]?.getAttribute('aria-pressed')).toBe(
            'true',
        );
        expect(container.querySelector('h2')?.textContent).toBe('O nas');
        expect(
            container.querySelector('input[type="hidden"][name="body"]'),
        ).toBeTruthy();
        expect(container.querySelector('textarea')).toBeNull();
    });

    it('keeps a blocked body in the source mode and shows the reason', async () => {
        const container = await render(
            <MarkdownField {...props({ value: TABLE })} />,
        );
        await waitFor(() =>
            (container.textContent ?? '').includes('Table is not supported.'),
        );

        expect(modeButtons(container)[0]?.disabled).toBe(true);
        expect(modeButtons(container)[1]?.getAttribute('aria-pressed')).toBe(
            'true',
        );
        expect(container.querySelector('textarea')?.value).toBe(TABLE);
        expect(container.querySelector('[role="textbox"]')).toBeNull();
    });

    it('reports the source through the textarea and previews it', async () => {
        const onChange = vi.fn();
        const container = await render(
            <Controlled initial={TABLE} onChange={onChange} />,
        );
        await waitFor(() => modeButtons(container)[0]?.disabled === true);

        const textarea = container.querySelector('textarea')!;

        await act(async () => {
            Object.getOwnPropertyDescriptor(
                window.HTMLTextAreaElement.prototype,
                'value',
            )!.set!.call(textarea, '## Nowa tresc');
            textarea.dispatchEvent(new Event('input', { bubbles: true }));
        });
        await waitFor(() => container.querySelector('section h2') !== null);

        expect(onChange).toHaveBeenLastCalledWith('## Nowa tresc');
        expect(container.querySelector('section h2')?.textContent).toBe(
            'Nowa tresc',
        );
        // The guard follows the source: the visual mode becomes available.
        expect(modeButtons(container)[0]?.disabled).toBe(false);
    });

    it('switches between the modes without changing the value', async () => {
        const container = await render(<MarkdownField {...props()} />);
        await waitFor(
            () => container.querySelector('[role="textbox"]') !== null,
        );

        await act(async () => {
            modeButtons(container)[1]?.click();
        });
        await waitFor(() => container.querySelector('textarea') !== null);

        expect(container.querySelector('textarea')?.value).toBe(BODY);

        await act(async () => {
            modeButtons(container)[0]?.click();
        });
        await waitFor(
            () => container.querySelector('[role="textbox"]') !== null,
        );

        expect(container.querySelector('h2')?.textContent).toBe('O nas');
        expect(
            container.querySelector<HTMLInputElement>(
                'input[type="hidden"][name="body"]',
            )?.value,
        ).toBe(BODY);
    });
});
