import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { act } from 'react';
import type { ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { I18nProvider } from '@/i18n';
import AdminAssistantChat from './chat';

type VisitOptions = {
    onSuccess?: (page: { flash?: Record<string, unknown> }) => void;
    onError?: (errors: Record<string, string>) => void;
    onFinish?: () => void;
};

const posts: {
    url: string;
    data: Record<string, unknown>;
    options: VisitOptions;
}[] = [];

const listeners: Record<string, ((event?: unknown) => void)[]> = {};

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children, href }: { children: ReactNode; href: string }) => (
        <a href={href}>{children}</a>
    ),
    router: {
        post: (
            url: string,
            data: Record<string, unknown>,
            options: VisitOptions,
        ) => {
            posts.push({ url, data, options });
        },
        on: (event: string, callback: (event?: unknown) => void) => {
            (listeners[event] ??= []).push(callback);

            return () => {};
        },
    },
    useForm: () => ({ data: {}, errors: {}, processing: false }),
    usePage: () => ({ props: { auth: { can: { manageSiteSettings: true } } } }),
    usePoll: () => ({ start: vi.fn(), stop: vi.fn() }),
}));

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

const errorMessages = {
    budget: 'Monthly assistant limit reached.',
    provider: 'The AI provider does not answer.',
    forbidden: 'You no longer have the right to this change.',
    timeout: 'That took too long.',
    unknown: 'Something went wrong.',
};

const initialPage = {
    props: {
        i18n: {
            locale: 'en',
            fallback: 'en',
            dir: 'ltr',
            messages: {
                admin: {
                    assistant: {
                        chat: {
                            errors: errorMessages,
                            set: { fields: 'Fields: :fields' },
                        },
                    },
                },
            },
        },
    },
} as unknown as Page<PageProps & SharedPageProps>;

const roots: Root[] = [];

type ChatProps = App.Data.Admin.Assistant.ChatPageData;

function entry(overrides: Partial<App.Data.ChangeLog.ChangeEntryData> = {}) {
    return {
        id: 1,
        position: 1,
        subjectType: 'page',
        subjectId: 5,
        operation: 'create' as const,
        title: 'About us',
        changedFields: ['title', 'slug'],
        undoneAt: null,
        pruned: false,
        editUrl: '/admin/pages/5/edit',
        ...overrides,
    };
}

function props(overrides: Partial<ChatProps> = {}): ChatProps {
    return {
        conversations: [],
        conversationId: null,
        messages: [],
        run: null,
        changeSet: null,
        available: true,
        reason: null,
        ...overrides,
    };
}

async function render(pageProps: ChatProps): Promise<HTMLElement> {
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    roots.push(root);

    await act(async () => {
        root.render(
            <I18nProvider initialPage={initialPage}>
                <AdminAssistantChat {...pageProps} />
            </I18nProvider>,
        );
    });

    return container;
}

function text(container: HTMLElement): string {
    return container.textContent ?? '';
}

/** Dialogs are portalled into the document body, outside the container. */
function dialogText(): string {
    return document.body.textContent ?? '';
}

function labels(container: HTMLElement): string[] {
    return Array.from(container.querySelectorAll('button')).map(
        (button) => button.textContent ?? '',
    );
}

afterEach(async () => {
    await act(async () => roots.splice(0).forEach((root) => root.unmount()));
    document.body.replaceChildren();
    posts.length = 0;

    for (const event of Object.keys(listeners)) {
        delete listeners[event];
    }
});

describe('assistant chat screen', () => {
    it('offers three example commands in an empty conversation', async () => {
        const container = await render(props());

        expect(text(container)).toContain('admin.assistant.chat.empty.title');
        expect(labels(container)).toEqual(
            expect.arrayContaining([
                'admin.assistant.chat.examples.page',
                'admin.assistant.chat.examples.faq',
                'admin.assistant.chat.examples.tone',
            ]),
        );
        expect(container.querySelector('textarea')).not.toBeNull();

        const example = Array.from(container.querySelectorAll('button')).find(
            (button) =>
                button.textContent === 'admin.assistant.chat.examples.page',
        );

        await act(async () => {
            example?.click();
        });

        expect(container.querySelector('textarea')?.value).toBe(
            'admin.assistant.chat.examples.page',
        );
    });

    it('shows the waiting state and blocks sending while the run is active', async () => {
        const container = await render(
            props({
                conversationId: 'c1',
                messages: [
                    { role: 'user', content: 'Add a page', createdAt: null },
                ],
                run: { id: 3, status: 'running', error: null, updatedAt: null },
                changeSet: null,
            }),
        );
        const field = container.querySelector('textarea');

        expect(field?.disabled).toBe(true);
        expect(text(container)).toContain('admin.assistant.chat.working');
        expect(text(container)).toContain('admin.assistant.chat.waitHint');

        await act(async () => {
            field?.dispatchEvent(
                new KeyboardEvent('keydown', {
                    key: 'Enter',
                    bubbles: true,
                    cancelable: true,
                }),
            );
        });

        expect(posts).toHaveLength(0);
    });

    it('keeps the pending answer on screen while the screen polls', async () => {
        const container = await render(
            props({
                conversationId: 'c1',
                messages: [
                    { role: 'user', content: 'Add a page', createdAt: null },
                ],
                run: { id: 3, status: 'running', error: null, updatedAt: null },
            }),
        );

        await act(async () => {
            listeners.start?.forEach((callback) => callback());
        });

        expect(text(container)).toContain('admin.assistant.chat.working');
        expect(text(container)).toContain('Add a page');
    });

    it('shows the skeleton while another conversation is loading', async () => {
        const container = await render(
            props({
                conversationId: 'c1',
                messages: [
                    { role: 'user', content: 'Add a page', createdAt: null },
                ],
            }),
        );

        await act(async () => {
            listeners.start?.forEach((callback) => callback());
        });

        expect(text(container)).not.toContain('Add a page');
        expect(container.querySelector('textarea')).not.toBeNull();
    });

    it('sends the command with the conversation of the thread', async () => {
        const container = await render(props({ conversationId: 'c1' }));
        const field = container.querySelector(
            'textarea',
        ) as HTMLTextAreaElement;

        const example = Array.from(container.querySelectorAll('button')).find(
            (button) =>
                button.textContent === 'admin.assistant.chat.examples.page',
        );

        await act(async () => {
            example?.click();
        });

        await act(async () => {
            field.dispatchEvent(
                new KeyboardEvent('keydown', {
                    key: 'Enter',
                    bubbles: true,
                    cancelable: true,
                }),
            );
        });

        expect(posts[0]?.url).toBe('/admin/assistant/chat');
        expect(posts[0]?.data).toEqual({
            prompt: 'admin.assistant.chat.examples.page',
            conversation_id: 'c1',
        });
    });

    it('lists the entries of the change set with its publish and discard actions', async () => {
        const container = await render(
            props({
                conversationId: 'c1',
                changeSet: {
                    id: 9,
                    source: 'assistant' as const,
                    status: 'open' as const,
                    summary: 'Added a page',
                    createdAt: null,
                    undoneAt: null,
                    entries: [
                        entry(),
                        entry({
                            id: 2,
                            operation: 'update',
                            title: 'Contact',
                            undoneAt: '2026-12-19T10:00:00+00:00',
                        }),
                    ],
                },
            }),
        );

        expect(text(container)).toContain('admin.assistant.chat.set.title');
        expect(text(container)).toContain('About us');
        expect(text(container)).toContain('Fields: title, slug');
        expect(text(container)).toContain('admin.assistant.chat.set.added');
        expect(labels(container)).toEqual(
            expect.arrayContaining([
                'admin.assistant.chat.set.undo',
                'admin.assistant.chat.set.publish',
                'admin.assistant.chat.set.discard',
            ]),
        );
        // The undone step offers no action any more.
        expect(
            container.querySelectorAll(
                'button[aria-label*="admin.assistant.chat.set.undoNamed"]',
            ),
        ).toHaveLength(1);
    });

    it('asks separately before undoing a step whose record changed', async () => {
        const container = await render(
            props({
                conversationId: 'c1',
                changeSet: {
                    id: 9,
                    source: 'assistant' as const,
                    status: 'open' as const,
                    summary: null,
                    createdAt: null,
                    undoneAt: null,
                    entries: [entry()],
                },
            }),
        );
        const undo = Array.from(container.querySelectorAll('button')).find(
            (button) => button.textContent === 'admin.assistant.chat.set.undo',
        );

        await act(async () => {
            undo?.click();
        });
        expect(posts[0]?.url).toBe('/admin/change-entries/1/undo');

        await act(async () => {
            posts[0]?.options.onSuccess?.({
                flash: {
                    undoOutcome: {
                        conflicts: [{ entryId: 1, fields: ['title'] }],
                    },
                },
            });
            posts[0]?.options.onFinish?.();
        });

        expect(text(container)).toContain('admin.assistant.chat.set.conflicts');
        const force = Array.from(container.querySelectorAll('button')).find(
            (button) => button.textContent === 'admin.assistant.chat.set.force',
        );

        await act(async () => {
            force?.click();
        });

        expect(dialogText()).toContain(
            'admin.assistant.chat.set.forceConfirmTitle',
        );

        const confirm = Array.from(document.querySelectorAll('button')).find(
            (button) =>
                button.textContent === 'admin.assistant.chat.set.forceConfirm',
        );

        await act(async () => {
            confirm?.click();
        });

        expect(posts[1]?.url).toBe('/admin/change-entries/1/undo');
        expect(posts[1]?.data).toEqual({ force: true });
    });

    it('reports what publishing did and leaves the card read-only', async () => {
        const container = await render(
            props({
                conversationId: 'c1',
                changeSet: {
                    id: 9,
                    source: 'assistant' as const,
                    status: 'open' as const,
                    summary: null,
                    createdAt: null,
                    undoneAt: null,
                    entries: [entry()],
                },
            }),
        );
        const publish = Array.from(container.querySelectorAll('button')).find(
            (button) =>
                button.textContent === 'admin.assistant.chat.set.publish',
        );

        await act(async () => {
            publish?.click();
        });
        expect(dialogText()).toContain(
            'admin.assistant.chat.set.publishConfirmTitle',
        );

        const confirm = Array.from(document.querySelectorAll('button')).find(
            (button) =>
                button.textContent ===
                'admin.assistant.chat.set.publishConfirm',
        );

        await act(async () => {
            confirm?.click();
        });

        expect(posts[0]?.url).toBe('/admin/change-sets/9/publish');

        await act(async () => {
            posts[0]?.options.onSuccess?.({
                flash: {
                    publishOutcome: {
                        published: [1],
                        conflicts: [],
                        refused: [],
                    },
                },
            });
        });

        expect(text(container)).toContain('admin.assistant.chat.set.published');
        expect(labels(container)).not.toContain(
            'admin.assistant.chat.set.publish',
        );
    });

    it('explains why the assistant is unavailable and offers no composer', async () => {
        const container = await render(
            props({ available: false, reason: 'queue' }),
        );

        expect(text(container)).toContain(
            'admin.assistant.chat.unavailable.queue',
        );
        expect(container.querySelector('textarea')).toBeNull();
        expect(
            container.querySelector('a[href="/admin/system"]'),
        ).not.toBeNull();
    });

    it('turns every run error code into its sentence and keeps the composer', async () => {
        for (const code of Object.keys(errorMessages)) {
            const container = await render(
                props({
                    conversationId: 'c1',
                    run: {
                        id: 1,
                        status: 'failed',
                        error: code,
                        updatedAt: null,
                    },
                }),
            );

            expect(text(container)).toContain(
                errorMessages[code as keyof typeof errorMessages],
            );
            expect(container.querySelector('textarea')?.disabled).toBe(false);

            await act(async () => {
                roots.splice(0).forEach((root) => root.unmount());
            });
        }
    });
});
