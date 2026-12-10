import type { Editor } from '@tiptap/react';
import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { MarkdownEditor, type MarkdownEditorProps } from './markdown-editor';
import type {
    RichTextFieldLabels,
    RichTextImagePicker,
} from './rich-text-document';

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

const labels: RichTextFieldLabels = {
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
    linkInvalid: 'Enter a valid http, https or mailto address.',
};

const imagePicker: RichTextImagePicker = {
    load: async () => [],
    previewUrl: (mediaId) => `/media/${mediaId}.jpg`,
    labels: {
        image: 'Add image',
        dialogTitle: 'Images',
        dialogDescription: 'Pick an image',
        searchLabel: 'Search',
        searchPlaceholder: 'Search',
        searchClear: 'Clear',
        listLabel: 'Results',
        loading: 'Loading',
        empty: 'No images',
        error: 'Failed',
        retry: 'Retry',
        selectRequired: 'Select an image',
        altLabel: 'Alt text',
        altHint: 'Describe the image',
        submit: 'Insert',
        cancel: 'Cancel',
        close: 'Close',
    },
};

const mountedRoots: Root[] = [];

function props(
    overrides: Partial<MarkdownEditorProps> = {},
): MarkdownEditorProps {
    return {
        id: 'body',
        name: 'body',
        labelId: 'body-label',
        invalid: false,
        required: false,
        disabled: false,
        value: '## O nas\n\nTekst **pogrubiony**.',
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

    for (let attempt = 0; attempt < 100; attempt++) {
        if (container.querySelector('[role="textbox"]')) {
            return container;
        }

        await act(async () => {
            await new Promise((resolve) => setTimeout(resolve, 10));
        });
    }

    throw new Error('Markdown editor did not render.');
}

function editorOf(container: HTMLElement): Editor {
    return (
        container.querySelector<HTMLElement>(
            '[role="textbox"]',
        ) as HTMLElement & {
            editor: Editor;
        }
    ).editor;
}

function button(container: HTMLElement, name: string): HTMLButtonElement {
    return container.querySelector<HTMLButtonElement>(
        `button[aria-label="${name}"]`,
    )!;
}

afterEach(async () => {
    await act(async () => {
        mountedRoots.splice(0).forEach((root) => root.unmount());
    });
    document.body.replaceChildren();
});

describe('MarkdownEditor', () => {
    it('renders the markdown source as formatted content', async () => {
        const container = await render(<MarkdownEditor {...props()} />);

        expect(container.querySelector('h2')?.textContent).toBe('O nas');
        expect(container.querySelector('strong')?.textContent).toBe(
            'pogrubiony',
        );
        expect(container.querySelector('[role="textbox"]')?.id).toBe('body');
    });

    it('reports edits as markdown', async () => {
        const onChange = vi.fn();
        const container = await render(
            <MarkdownEditor {...props({ onChange, value: 'Tekst' })} />,
        );

        await act(async () => {
            editorOf(container).commands.focus('end');
            editorOf(container).commands.insertContent(' i dopisek');
        });

        expect(onChange).toHaveBeenLastCalledWith('Tekst i dopisek');
    });

    it('keeps a DAM image as a media reference', async () => {
        const onChange = vi.fn();
        const container = await render(
            <MarkdownEditor
                {...props({
                    onChange,
                    value: '![Logo](media:7)',
                    imagePicker,
                })}
            />,
        );
        const image = container.querySelector('img[data-media-id="7"]');

        expect(image?.getAttribute('src')).toBe('/media/7.jpg');
        expect(editorOf(container).getMarkdown()).toBe('![Logo](media:7)');

        await act(async () => {
            editorOf(container).commands.insertContent({
                type: 'image',
                attrs: { mediaId: 9, alt: 'Zespol' },
            });
        });

        expect(onChange).toHaveBeenLastCalledWith(
            expect.stringContaining('![Zespol](media:9)'),
        );
    });

    it('holds code blocks and every heading level', async () => {
        const container = await render(
            <MarkdownEditor
                {...props({ value: '# h1\n\n```php\n<?php\n```' })}
            />,
        );
        const json = JSON.stringify(editorOf(container).getJSON());

        expect(json).toContain('"level":1');
        expect(json).toContain('codeBlock');
    });

    it('applies toolbar commands and reports the markdown', async () => {
        const onChange = vi.fn();
        const container = await render(
            <MarkdownEditor {...props({ onChange, value: 'Tekst' })} />,
        );

        await act(async () => {
            editorOf(container).commands.selectAll();
        });
        await act(async () => {
            button(container, 'Bold').click();
        });

        expect(onChange).toHaveBeenLastCalledWith('**Tekst**');
        expect(button(container, 'Bold').getAttribute('aria-pressed')).toBe(
            'true',
        );
    });

    it('applies an external value without echoing onChange', async () => {
        const onChange = vi.fn();
        const container = document.createElement('div');
        document.body.append(container);
        const root = createRoot(container);
        mountedRoots.push(root);

        await act(async () => {
            root.render(<MarkdownEditor {...props({ onChange })} />);
        });
        await act(async () => {
            root.render(
                <MarkdownEditor
                    {...props({ onChange, value: '### Nowa tresc' })}
                />,
            );
        });

        expect(container.querySelector('h3')?.textContent).toBe('Nowa tresc');
        expect(onChange).not.toHaveBeenCalled();
    });
});
