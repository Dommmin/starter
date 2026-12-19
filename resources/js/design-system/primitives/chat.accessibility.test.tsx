import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { act, createRef, useState } from 'react';
import type { ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { I18nProvider } from '@/i18n';
import { ChatComposer } from './chat-composer';
import type { ChatComposerHandle } from './chat-composer';
import { ChatMessage } from './chat-message';
import { ChatThread } from './chat-thread';

vi.mock('@inertiajs/react', () => ({
    Link: ({ children }: { children: ReactNode }) => <a>{children}</a>,
    router: { on: () => () => {} },
}));

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

const initialPage = {
    props: {
        i18n: {
            locale: 'en',
            fallback: 'en',
            dir: 'ltr',
            messages: {},
        },
    },
} as unknown as Page<PageProps & SharedPageProps>;

const roots: Root[] = [];

async function render(node: ReactNode): Promise<HTMLElement> {
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    roots.push(root);

    await act(async () => {
        root.render(
            <I18nProvider initialPage={initialPage}>{node}</I18nProvider>,
        );
    });

    return container;
}

function pressEnter(
    field: HTMLTextAreaElement,
    options: { shift?: boolean; composing?: boolean } = {},
) {
    const event = new KeyboardEvent('keydown', {
        key: 'Enter',
        shiftKey: options.shift ?? false,
        bubbles: true,
        cancelable: true,
    });

    if (options.composing) {
        Object.defineProperty(event, 'isComposing', { value: true });
    }

    field.dispatchEvent(event);
}

/** Renders the same tree again, the way a parent re-renders its children. */
async function rerender(node: ReactNode): Promise<void> {
    const root = roots[roots.length - 1];

    await act(async () => {
        root.render(
            <I18nProvider initialPage={initialPage}>{node}</I18nProvider>,
        );
    });
}

afterEach(async () => {
    await act(async () => roots.splice(0).forEach((root) => root.unmount()));
    document.body.replaceChildren();
    vi.unstubAllGlobals();
});

function Composer({
    onSubmit,
    disabled = false,
}: {
    onSubmit: () => void;
    disabled?: boolean;
}) {
    const [value, setValue] = useState('Add a page');

    return (
        <ChatComposer
            label="Command"
            value={value}
            onChange={setValue}
            onSubmit={onSubmit}
            submitLabel="Send"
            disabled={disabled}
            hint="Wait for the answer"
        />
    );
}

describe('ChatComposer', () => {
    it('sends with Enter and keeps the caret in the field', async () => {
        const onSubmit = vi.fn();
        const container = await render(<Composer onSubmit={onSubmit} />);
        const field = container.querySelector('textarea');

        expect(field).not.toBeNull();
        expect(container.querySelector('label')?.textContent).toBe('Command');
        expect(field?.getAttribute('aria-describedby')).toBeTruthy();

        await act(async () => {
            pressEnter(field as HTMLTextAreaElement);
        });

        expect(onSubmit).toHaveBeenCalledTimes(1);
        expect(document.activeElement).toBe(field);
    });

    it('adds a line with Shift+Enter and never sends while composing', async () => {
        const onSubmit = vi.fn();
        const container = await render(<Composer onSubmit={onSubmit} />);
        const field = container.querySelector(
            'textarea',
        ) as HTMLTextAreaElement;

        await act(async () => {
            pressEnter(field, { shift: true });
            pressEnter(field, { composing: true });
        });

        expect(onSubmit).not.toHaveBeenCalled();
    });

    it('sends nothing while the composer is disabled or empty', async () => {
        const onSubmit = vi.fn();
        const disabled = await render(
            <Composer onSubmit={onSubmit} disabled />,
        );

        await act(async () => {
            pressEnter(
                disabled.querySelector('textarea') as HTMLTextAreaElement,
            );
        });
        expect(onSubmit).not.toHaveBeenCalled();

        const empty = await render(
            <ChatComposer
                label="Command"
                value="   "
                onChange={() => {}}
                onSubmit={onSubmit}
                submitLabel="Send"
            />,
        );

        await act(async () => {
            pressEnter(empty.querySelector('textarea') as HTMLTextAreaElement);
        });
        expect(onSubmit).not.toHaveBeenCalled();
    });

    it('gives the caret back when the field is enabled again', async () => {
        const onSubmit = vi.fn();
        const container = await render(<Composer onSubmit={onSubmit} />);
        const field = container.querySelector(
            'textarea',
        ) as HTMLTextAreaElement;

        field.focus();
        await act(async () => {
            pressEnter(field);
        });
        expect(onSubmit).toHaveBeenCalledTimes(1);

        await rerender(<Composer onSubmit={onSubmit} disabled />);
        // A disabled field drops the focus in the browser: the caret goes
        // somewhere else until the field is usable again.
        const elsewhere = document.createElement('button');
        document.body.append(elsewhere);
        elsewhere.focus();
        expect(document.activeElement).not.toBe(field);

        await rerender(<Composer onSubmit={onSubmit} />);

        expect(document.activeElement).toBe(field);
    });

    it('moves the caret into the field through its ref', async () => {
        const ref = createRef<ChatComposerHandle>();
        const container = await render(
            <ChatComposer
                ref={ref}
                label="Command"
                value="Hello"
                onChange={() => {}}
                onSubmit={() => {}}
                submitLabel="Send"
            />,
        );
        const field = container.querySelector(
            'textarea',
        ) as HTMLTextAreaElement;

        expect(document.activeElement).not.toBe(field);

        await act(async () => {
            ref.current?.focus();
        });

        expect(document.activeElement).toBe(field);
    });
});

describe('ChatThread', () => {
    it('is a polite log that scrolls to the newest message at the bottom', async () => {
        const scrollTo = vi.fn();
        vi.spyOn(HTMLElement.prototype, 'scrollTo').mockImplementation(
            scrollTo,
        );
        const container = await render(
            <ChatThread label="Conversation">
                <p>First</p>
            </ChatThread>,
        );
        const log = container.querySelector('[role="log"]') as HTMLElement;

        expect(log.getAttribute('aria-live')).toBe('polite');
        expect(log.getAttribute('aria-label')).toBe('Conversation');
        // The first paint jumps: there is nothing to animate from.
        expect(scrollTo).toHaveBeenCalledWith({ top: 0, behavior: 'auto' });

        scrollTo.mockClear();
        await rerender(
            <ChatThread label="Conversation">
                <p>First</p>
                <p>Second</p>
            </ChatThread>,
        );

        expect(scrollTo).toHaveBeenCalledWith({
            top: 0,
            behavior: 'smooth',
        });
    });

    it('leaves the reading position alone when the reader scrolled up', async () => {
        const scrollTo = vi.fn();
        vi.spyOn(HTMLElement.prototype, 'scrollTo').mockImplementation(
            scrollTo,
        );
        const container = await render(
            <ChatThread label="Conversation">
                <p>First</p>
            </ChatThread>,
        );
        const log = container.querySelector('[role="log"]') as HTMLElement;
        scrollTo.mockClear();

        Object.defineProperty(log, 'scrollHeight', { value: 1000 });
        Object.defineProperty(log, 'clientHeight', { value: 200 });
        Object.defineProperty(log, 'scrollTop', { value: 100, writable: true });

        await act(async () => {
            log.dispatchEvent(new Event('scroll'));
        });

        await act(async () => {
            scrollTo.mockClear();
            log.dispatchEvent(new Event('scroll'));
        });

        expect(scrollTo).not.toHaveBeenCalled();
    });

    it('jumps instead of animating with reduced motion', async () => {
        const scrollTo = vi.fn();
        vi.spyOn(HTMLElement.prototype, 'scrollTo').mockImplementation(
            scrollTo,
        );
        vi.stubGlobal('matchMedia', (query: string) => ({
            matches: query.includes('reduce'),
        }));

        await render(
            <ChatThread label="Conversation">
                <p>First</p>
            </ChatThread>,
        );

        expect(scrollTo).toHaveBeenCalledWith({ top: 0, behavior: 'auto' });
    });
});

describe('ChatMessage', () => {
    it('names the author and keeps the text of the message', async () => {
        const container = await render(
            <>
                <ChatMessage role="user" author="You" time="10:00">
                    Add a page
                </ChatMessage>
                <ChatMessage role="assistant" author="Assistant">
                    Done
                </ChatMessage>
            </>,
        );
        const messages = container.querySelectorAll('[data-role]');

        expect(messages).toHaveLength(2);
        expect(messages[0].getAttribute('data-role')).toBe('user');
        expect(messages[0].textContent).toContain('You');
        expect(messages[0].textContent).toContain('10:00');
        expect(messages[0].textContent).toContain('Add a page');
        expect(messages[1].getAttribute('data-role')).toBe('assistant');
        expect(messages[1].textContent).toContain('Done');
    });
});
