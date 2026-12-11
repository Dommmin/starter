import type { Editor } from '@tiptap/react';
import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeAll, describe, expect, it, vi } from 'vite-plus/test';
import {
    RichTextField,
    type RichTextDocument,
    type RichTextFieldLabels,
    type RichTextLinkPicker,
} from './rich-text-field';

vi.mock('@inertiajs/react', () => ({
    Link: ({ children }: { children: ReactNode }) => <a>{children}</a>,
}));

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

/** Every label is its own key, so buttons are found by key name. */
const keys = <T,>() =>
    new Proxy({} as Record<string, unknown>, {
        get: (_, key) => (typeof key === 'string' ? key : undefined),
    }) as T;

const labels = new Proxy({} as Record<string, unknown>, {
    get: (_, key) => {
        if (key === 'blocks') {
            return keys();
        }

        if (key === 'fullPreview') {
            return undefined;
        }

        return typeof key === 'string' ? key : undefined;
    },
}) as unknown as RichTextFieldLabels;

const linkPicker: RichTextLinkPicker = {
    load: vi.fn(async () => [
        { title: 'Pricing', url: '/en/pricing', typeLabel: 'Page' },
    ]),
    labels: keys(),
};

const roots: Root[] = [];

beforeAll(async () => {
    await Promise.all([
        import('./rich-text-editor'),
        import('./rich-text-block-dialogs'),
    ]);
}, 30_000);

afterEach(async () => {
    await act(async () => {
        roots.splice(0).forEach((root) => root.unmount());
    });
    document.body.replaceChildren();
});

async function waitFor<T>(find: () => T | null | undefined): Promise<T> {
    for (let attempt = 0; attempt < 200; attempt++) {
        const found = find();

        if (found) {
            return found;
        }

        await act(async () => {
            await new Promise((resolve) => setTimeout(resolve, 10));
        });
    }

    throw new Error('Element did not appear.');
}

async function renderEditor(
    value: RichTextDocument,
    onChange: (value: RichTextDocument) => void,
): Promise<Editor> {
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    roots.push(root);

    await act(async () => {
        root.render(
            <RichTextField
                id="body"
                name="body"
                label="Body"
                value={value}
                onChange={onChange}
                labels={labels}
                linkPicker={linkPicker}
            />,
        );
    });

    const surface = await waitFor(() =>
        container.querySelector<HTMLElement & { editor: Editor }>(
            '[role="textbox"]',
        ),
    );

    return surface.editor;
}

async function click(find: () => HTMLElement | null | undefined) {
    const element = await waitFor(find);

    await act(async () => {
        element.click();
    });
}

const tool = (name: string) => () =>
    document.querySelector<HTMLButtonElement>(`button[aria-label="${name}"]`);

const byText = (text: string) => () =>
    Array.from(document.querySelectorAll('button')).find(
        (button) => button.textContent?.trim() === text,
    );

const input = (name: string) => () =>
    document.querySelector<HTMLInputElement>(`input[name="${name}"]`);

async function type(name: string, value: string) {
    const field = await waitFor(input(name));

    await act(async () => {
        // Through the prototype setter, so React sees the change.
        Reflect.set(HTMLInputElement.prototype, 'value', value, field);
        field.dispatchEvent(new Event('input', { bubbles: true }));
    });
}

describe('rich text links and block editing', () => {
    it('links the selection to content picked from the search', async () => {
        const onChange = vi.fn();
        const editor = await renderEditor(
            {
                type: 'doc',
                content: [
                    {
                        type: 'paragraph',
                        content: [{ type: 'text', text: 'Prices' }],
                    },
                ],
            },
            onChange,
        );

        await act(async () => {
            editor.commands.selectAll();
        });
        await click(tool('link'));
        await type('body-link-search', 'pri');
        await click(() =>
            Array.from(document.querySelectorAll('button')).find((button) =>
                button.textContent?.includes('/en/pricing'),
            ),
        );

        expect((await waitFor(input('body-link-url'))).value).toBe(
            '/en/pricing',
        );

        await click(byText('linkSubmit'));

        expect(JSON.stringify(onChange.mock.lastCall?.[0])).toContain(
            '"href":"/en/pricing"',
        );
    });

    it('changes the selected button instead of inserting a second one', async () => {
        const onChange = vi.fn();
        const editor = await renderEditor(
            {
                type: 'doc',
                content: [
                    {
                        type: 'ctaButton',
                        attrs: { href: '/old', label: 'Old label' },
                    },
                ],
            },
            onChange,
        );

        expect(tool('edit')()).toBeNull();

        await act(async () => {
            editor.commands.setNodeSelection(0);
        });
        await click(tool('edit'));

        expect((await waitFor(input('body-button-label'))).value).toBe(
            'Old label',
        );

        await type('body-button-label', 'New label');
        await click(byText('save'));

        const saved = onChange.mock.lastCall?.[0] as RichTextDocument;

        expect(
            saved.content?.filter((node) => node.type === 'ctaButton'),
        ).toEqual([
            {
                type: 'ctaButton',
                attrs: { href: '/old', label: 'New label' },
            },
        ]);
    });
});
