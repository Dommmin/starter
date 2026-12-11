import { act, type ReactNode, useState } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { renderToString } from 'react-dom/server';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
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
    mode: 'View',
    write: 'Write',
    split: 'Side by side',
    preview: 'Preview',
    previewEmpty: 'Nothing to preview yet.',
    taskList: 'Task list',
    fullscreen: 'Full screen',
    exitFullscreen: 'Exit full screen',
    copy: 'Copy code',
    copied: 'Copied',
};

const BODY = '## O nas\n\nTekst **pogrubiony**.';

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

function button(container: HTMLElement, name: string): HTMLButtonElement {
    const found = Array.from(container.querySelectorAll('button')).find(
        (item) =>
            (item.getAttribute('aria-label') ?? item.textContent) === name,
    );

    if (!found) {
        throw new Error(`No button "${name}".`);
    }

    return found;
}

afterEach(async () => {
    await act(async () => {
        mountedRoots.splice(0).forEach((root) => root.unmount());
    });
    document.body.replaceChildren();
});

describe('MarkdownField', () => {
    it('renders the source and its preview during SSR', () => {
        const html = renderToString(<MarkdownField {...props()} />);

        expect(html).toContain('<textarea');
        expect(html).toContain('<h2');
    });

    it('labels the source and shows what a visitor will see', async () => {
        const container = await render(<MarkdownField {...props()} />);

        expect(container.querySelector('label')?.htmlFor).toBe('body');
        expect(container.querySelector('textarea')?.value).toBe(BODY);
        // The renderer binds the one-letter word with a non-breaking space.
        expect(container.querySelector('section h2')?.textContent).toBe(
            'O\u00a0nas',
        );
    });

    it('formats the selection from the toolbar and by shortcut', async () => {
        const onChange = vi.fn();
        const container = await render(
            <Controlled initial="slowo" onChange={onChange} />,
        );
        const textarea = container.querySelector('textarea')!;
        textarea.setSelectionRange(0, 5);

        await act(async () => button(container, 'Bold').click());

        expect(onChange).toHaveBeenLastCalledWith('**slowo**');

        await act(async () => {
            textarea.dispatchEvent(
                new KeyboardEvent('keydown', {
                    key: 'b',
                    metaKey: true,
                    bubbles: true,
                }),
            );
        });

        expect(onChange).toHaveBeenLastCalledWith('slowo');
    });

    it('hides the source in the preview view without dropping its value', async () => {
        const container = await render(<MarkdownField {...props()} />);

        await act(async () => button(container, 'Preview').click());

        expect(container.querySelector('textarea')?.value).toBe(BODY);
        expect(container.querySelector('textarea')?.className).toContain(
            'hidden',
        );
        expect(button(container, 'Bold').disabled).toBe(true);
    });

    it('inserts a library image as a media reference', async () => {
        const onChange = vi.fn();
        const container = await render(
            <MarkdownField
                {...props({
                    value: '',
                    onChange,
                    imagePicker: {
                        load: async () => [
                            {
                                id: 7,
                                name: 'logo.png',
                                alt: 'Logo',
                                thumbnailUrl: '/thumb/7',
                                width: 100,
                                height: 100,
                            },
                        ],
                        previewUrl: (id) => `/media/${id}`,
                        labels: {
                            image: 'Image',
                            dialogTitle: 'Choose image',
                            dialogDescription: 'From the library',
                            searchLabel: 'Search',
                            searchPlaceholder: 'Search',
                            searchClear: 'Clear',
                            listLabel: 'Images',
                            loading: 'Loading',
                            empty: 'No images',
                            error: 'Failed',
                            retry: 'Retry',
                            altLabel: 'Alt text',
                            altHint: 'Describe the image',
                            selectRequired: 'Pick an image',
                            submit: 'Insert',
                            cancel: 'Cancel',
                            close: 'Close',
                        },
                    },
                })}
            />,
        );

        await act(async () => button(container, 'Image').click());
        await vi.waitFor(async () => {
            await act(async () => {});
            expect(
                document.querySelector('input[type="radio"]'),
            ).not.toBeNull();
        });
        await act(async () =>
            document
                .querySelector<HTMLInputElement>('input[type="radio"]')!
                .click(),
        );
        await act(async () => button(document.body, 'Insert').click());

        await vi.waitFor(() =>
            expect(onChange).toHaveBeenLastCalledWith('![Logo](media:7)'),
        );
    });
});
