import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { act } from 'react';
import type { ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { I18nProvider } from '@/i18n';
import AdminAssistantChat from './chat';

type VisitOptions = {
    onSuccess?: (page: { flash?: Record<string, unknown> }) => void;
    onFlash?: (flash: Record<string, unknown>) => void;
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
    Link: ({
        children,
        href,
        'aria-label': ariaLabel,
    }: {
        children: ReactNode;
        href: string;
        'aria-label'?: string;
    }) => (
        <a href={href} aria-label={ariaLabel}>
            {children}
        </a>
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
                            set: {
                                fields: 'Fields: :fields',
                                settingsChangesTitle: 'Goes live on publish',
                                settingsChangesNeutralTitle: 'Settings change',
                                settingsEmpty: 'empty',
                                settingsChange: ':before => :after',
                            },
                        },
                    },
                    revisions: {
                        diff: {
                            fields: {
                                title: 'Title',
                                slug: 'Address',
                                site_name: 'Site name',
                            },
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
        changedFields: [
            '_visibility',
            'translations.en.title',
            'translations.pl.title',
            'slug',
        ],
        undoneAt: null,
        pruned: false,
        editUrl: '/admin/pages/5/edit',
        settingsChanges: [],
        ...overrides,
    };
}

function props(overrides: Partial<ChatProps> = {}): ChatProps {
    return {
        conversations: [],
        conversationId: null,
        messages: [],
        run: null,
        changeSets: [],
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

function changeSet(
    overrides: Partial<App.Data.ChangeLog.ChangeSetData> = {},
): App.Data.ChangeLog.ChangeSetData {
    return {
        id: 9,
        source: 'assistant' as const,
        status: 'open' as const,
        summary: null,
        createdAt: null,
        undoneAt: null,
        entries: [entry()],
        homeSections: [],
        ...overrides,
    };
}

/** Renders the same screen again, the way Inertia swaps the page props. */
async function rerender(pageProps: ChatProps): Promise<void> {
    const root = roots[roots.length - 1];

    await act(async () => {
        root.render(
            <I18nProvider initialPage={initialPage}>
                <AdminAssistantChat {...pageProps} />
            </I18nProvider>,
        );
    });
}

/** Fires `inertia:start` the way the router does: `{ detail: { visit } }`. */
async function fireStart(visit: Record<string, unknown>): Promise<void> {
    await act(async () => {
        listeners.start?.forEach((callback) => callback({ detail: { visit } }));
    });
}

function pressEnter(field: HTMLTextAreaElement): void {
    field.dispatchEvent(
        new KeyboardEvent('keydown', {
            key: 'Enter',
            bubbles: true,
            cancelable: true,
        }),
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
        // The caret lands in the composer, so Enter sends the example.
        expect(document.activeElement).toBe(
            container.querySelector('textarea'),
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
                changeSets: [],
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

        await fireStart({
            method: 'get',
            url: '/admin/assistant/chat/c1',
            only: ['messages', 'run', 'changeSets'],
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

        await fireStart({ method: 'get', url: '/admin/assistant/chat/c2' });

        expect(text(container)).not.toContain('Add a page');
        expect(container.querySelector('textarea')).not.toBeNull();
    });

    it('keeps the thread while a command, an undo or a publish is sent', async () => {
        const container = await render(
            props({
                conversationId: 'c1',
                messages: [
                    { role: 'user', content: 'Add a page', createdAt: null },
                ],
            }),
        );

        await fireStart({ method: 'post', url: '/admin/assistant/chat' });
        expect(text(container)).toContain('Add a page');

        await fireStart({
            method: 'post',
            url: '/admin/change-entries/1/undo',
        });
        expect(text(container)).toContain('Add a page');

        await fireStart({
            method: 'post',
            url: '/admin/change-sets/9/publish',
        });
        expect(text(container)).toContain('Add a page');

        // The same conversation again, and a poll of it, load no other thread.
        await fireStart({ method: 'get', url: '/admin/assistant/chat/c1' });
        expect(text(container)).toContain('Add a page');

        await fireStart({
            method: 'get',
            url: '/admin/assistant/chat/c1',
            only: ['messages', 'run'],
        });
        expect(text(container)).toContain('Add a page');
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
                changeSets: [
                    {
                        id: 9,
                        source: 'assistant' as const,
                        status: 'open' as const,
                        summary: 'Added a page',
                        createdAt: null,
                        undoneAt: null,
                        homeSections: [],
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
                ],
            }),
        );

        expect(text(container)).toContain('admin.assistant.chat.set.title');
        expect(text(container)).toContain('About us');
        // Technical keys are left out, translated fields read as labels.
        expect(text(container)).toContain(
            'Fields: Title (EN), Title (PL), Address',
        );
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

    it('offers to undo the whole set only once it is published', async () => {
        const container = await render(
            props({
                conversationId: 'c1',
                changeSets: [
                    changeSet({ id: 9, status: 'open' }),
                    changeSet({ id: 10, status: 'published' }),
                ],
            }),
        );
        const undoSet = Array.from(container.querySelectorAll('button')).filter(
            (button) =>
                button.textContent === 'admin.assistant.chat.set.undoSet',
        );

        expect(undoSet).toHaveLength(1);

        await act(async () => {
            undoSet[0]?.click();
        });
        expect(dialogText()).toContain(
            'admin.assistant.chat.set.undoSetConfirmTitle',
        );

        const confirm = Array.from(document.querySelectorAll('button')).find(
            (button) =>
                button.textContent ===
                'admin.assistant.chat.set.undoSetConfirm',
        );

        await act(async () => {
            confirm?.click();
        });

        expect(posts.at(-1)?.url).toBe('/admin/change-sets/10/undo');

        await act(async () => {
            posts.at(-1)?.options.onFlash?.({
                undoOutcome: {
                    conflicts: [{ entryId: 1, fields: ['title'] }],
                    refused: [],
                },
            });
            posts.at(-1)?.options.onError?.({ conflicts: '#1: title' });
            posts.at(-1)?.options.onFinish?.();
        });

        expect(text(container)).toContain(
            'admin.assistant.chat.set.undoSetSkipped',
        );
    });

    it('asks separately before undoing a step whose record changed', async () => {
        const container = await render(
            props({
                conversationId: 'c1',
                changeSets: [
                    {
                        id: 9,
                        source: 'assistant' as const,
                        status: 'open' as const,
                        summary: null,
                        createdAt: null,
                        undoneAt: null,
                        homeSections: [],
                        entries: [entry()],
                    },
                ],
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
            // The server answers a conflict with flash data and an error
            // under `conflicts`: Inertia calls onFlash, then onError.
            posts[0]?.options.onFlash?.({
                undoOutcome: {
                    conflicts: [{ entryId: 1, fields: ['title'] }],
                },
            });
            posts[0]?.options.onError?.({ conflicts: '#1: title' });
            posts[0]?.options.onFinish?.();
        });

        expect(text(container)).toContain('admin.assistant.chat.set.conflicts');
        expect(text(container)).not.toContain('#1: title');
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

    it('reports what publishing did and keeps every step undoable', async () => {
        const container = await render(
            props({ conversationId: 'c1', changeSets: [changeSet()] }),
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
        // The dialog stays open, with its own question, while the request runs.
        expect(dialogText()).toContain(
            'admin.assistant.chat.set.publishConfirmTitle',
        );

        await act(async () => {
            posts[0]?.options.onFlash?.({
                publishOutcome: {
                    published: [1],
                    conflicts: [],
                    refused: [],
                },
            });
            posts[0]?.options.onFinish?.();
        });

        expect(text(container)).toContain('admin.assistant.chat.set.published');
        expect(text(container)).toContain(
            'admin.assistant.chat.set.status.published',
        );
        expect(labels(container)).not.toContain(
            'admin.assistant.chat.set.publish',
        );
        expect(labels(container)).not.toContain(
            'admin.assistant.chat.set.discard',
        );
        // Undoing a published step restores the data from before the assistant.
        expect(labels(container)).toContain('admin.assistant.chat.set.undo');
        expect(
            container.querySelector(
                'a[aria-label*="admin.assistant.chat.set.openNamed"]',
            ),
        ).not.toBeNull();
        expect(
            container.querySelector('a[href="/admin/pages/5/edit"]'),
        ).not.toBeNull();
    });

    it('never shows the outcome of one set on the set of another conversation', async () => {
        const container = await render(
            props({ conversationId: 'c1', changeSets: [changeSet()] }),
        );
        const publish = Array.from(container.querySelectorAll('button')).find(
            (button) =>
                button.textContent === 'admin.assistant.chat.set.publish',
        );

        await act(async () => {
            publish?.click();
        });

        const confirm = Array.from(document.querySelectorAll('button')).find(
            (button) =>
                button.textContent ===
                'admin.assistant.chat.set.publishConfirm',
        );

        await act(async () => {
            confirm?.click();
        });
        await act(async () => {
            posts[0]?.options.onFlash?.({
                publishOutcome: {
                    published: [1],
                    conflicts: [],
                    refused: [],
                },
            });
            posts[0]?.options.onFinish?.();
        });

        expect(text(container)).toContain('admin.assistant.chat.set.published');

        await rerender(
            props({
                conversationId: 'c2',
                changeSets: [
                    changeSet({
                        id: 10,
                        entries: [entry({ id: 2, title: 'Contact' })],
                    }),
                ],
            }),
        );

        expect(text(container)).not.toContain(
            'admin.assistant.chat.set.published',
        );
        expect(text(container)).toContain(
            'admin.assistant.chat.set.status.open',
        );
        expect(labels(container)).toEqual(
            expect.arrayContaining([
                'admin.assistant.chat.set.publish',
                'admin.assistant.chat.set.discard',
            ]),
        );
    });

    it('shows a card for every open set of the conversation', async () => {
        const container = await render(
            props({
                conversationId: 'c1',
                changeSets: [
                    changeSet({ id: 9, summary: 'Earlier message' }),
                    changeSet({
                        id: 10,
                        summary: 'Later message',
                        entries: [entry({ id: 2, title: 'Contact' })],
                    }),
                ],
            }),
        );

        expect(text(container)).toContain('Earlier message');
        expect(text(container)).toContain('Later message');
        expect(
            labels(container).filter(
                (label) => label === 'admin.assistant.chat.set.publish',
            ),
        ).toHaveLength(2);
    });

    it('keeps the set open when publishing published nothing', async () => {
        const container = await render(
            props({
                conversationId: 'c1',
                changeSets: [
                    changeSet({
                        entries: [entry(), entry({ id: 2, title: 'Contact' })],
                    }),
                ],
            }),
        );
        const publish = Array.from(container.querySelectorAll('button')).find(
            (button) =>
                button.textContent === 'admin.assistant.chat.set.publish',
        );

        await act(async () => {
            publish?.click();
        });

        const confirm = Array.from(document.querySelectorAll('button')).find(
            (button) =>
                button.textContent ===
                'admin.assistant.chat.set.publishConfirm',
        );

        await act(async () => {
            confirm?.click();
        });
        await act(async () => {
            posts[0]?.options.onFlash?.({
                publishOutcome: {
                    published: [],
                    conflicts: [{ entryId: 1, fields: ['title'] }],
                    refused: [{ entryId: 2, reason: 'forbidden' }],
                },
            });
            posts[0]?.options.onError?.({ conflicts: '#1: title' });
            posts[0]?.options.onFinish?.();
        });

        expect(text(container)).not.toContain(
            'admin.assistant.chat.set.status.published',
        );
        // No success alert ("published :count"), only the skipped entries.
        expect(text(container)).not.toMatch(
            /admin\.assistant\.chat\.set\.published(?!Skipped)/,
        );
        expect(text(container)).toContain(
            'admin.assistant.chat.set.status.open',
        );
        expect(text(container)).toContain(
            'admin.assistant.chat.set.nothingPublished',
        );
        expect(text(container)).toContain(
            'admin.assistant.chat.set.publishConflict',
        );
        expect(text(container)).toContain(
            'admin.assistant.chat.set.publishRefused',
        );
        expect(labels(container)).toEqual(
            expect.arrayContaining([
                'admin.assistant.chat.set.publish',
                'admin.assistant.chat.set.discard',
            ]),
        );
    });

    it('marks an entry that stays a draft and counts it as handled', async () => {
        const container = await render(
            props({
                conversationId: 'c1',
                changeSets: [
                    changeSet({
                        entries: [entry(), entry({ id: 2, title: 'Contact' })],
                    }),
                ],
            }),
        );

        expect(text(container)).not.toContain(
            'admin.assistant.chat.set.keptDraft',
        );

        const publish = Array.from(container.querySelectorAll('button')).find(
            (button) =>
                button.textContent === 'admin.assistant.chat.set.publish',
        );

        await act(async () => {
            publish?.click();
        });

        const confirm = Array.from(document.querySelectorAll('button')).find(
            (button) =>
                button.textContent ===
                'admin.assistant.chat.set.publishConfirm',
        );

        await act(async () => {
            confirm?.click();
        });
        await act(async () => {
            posts[0]?.options.onFlash?.({
                publishOutcome: {
                    published: [],
                    conflicts: [],
                    refused: [],
                    kept: [1, 2],
                },
            });
            posts[0]?.options.onFinish?.();
        });

        expect(
            text(container).match(/admin\.assistant\.chat\.set\.keptDraft/g),
        ).toHaveLength(2);
        expect(text(container)).toContain(
            'admin.assistant.chat.set.status.published',
        );
        expect(text(container)).not.toContain(
            'admin.assistant.chat.set.nothingPublished',
        );
        expect(labels(container)).not.toContain(
            'admin.assistant.chat.set.publish',
        );
    });

    it('blocks publish, discard and undo while the answer is being written', async () => {
        const container = await render(
            props({
                conversationId: 'c1',
                run: { id: 3, status: 'queued', error: null, updatedAt: null },
                changeSets: [changeSet()],
            }),
        );

        for (const name of ['publish', 'discard', 'undo']) {
            const button = Array.from(
                container.querySelectorAll('button'),
            ).find(
                (candidate) =>
                    candidate.textContent ===
                    `admin.assistant.chat.set.${name}`,
            );

            expect(button?.disabled).toBe(true);
        }
    });

    it('gives the caret back to the composer when the answer is done', async () => {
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

        field.focus();
        expect(document.activeElement).toBe(field);

        await act(async () => {
            pressEnter(field);
        });
        expect(posts).toHaveLength(1);

        const running = props({
            conversationId: 'c1',
            messages: [
                { role: 'user', content: 'Add a page', createdAt: null },
            ],
            run: { id: 3, status: 'running', error: null, updatedAt: null },
        });

        await rerender(running);
        expect(field.disabled).toBe(true);
        // A disabled field drops the focus in the browser: the caret goes
        // somewhere else while the answer is written.
        const elsewhere = document.createElement('button');
        document.body.append(elsewhere);
        elsewhere.focus();
        expect(document.activeElement).not.toBe(field);

        await rerender({
            ...running,
            run: { id: 3, status: 'done', error: null, updatedAt: null },
        });

        expect(field.disabled).toBe(false);
        expect(document.activeElement).toBe(field);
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
    describe('site settings proposal', () => {
        it('shows the values a settings step will change as a labelled list', async () => {
            const container = await render(
                props({
                    conversationId: 'c1',
                    changeSets: [
                        changeSet({
                            entries: [
                                entry({
                                    subjectType: 'site-settings',
                                    operation: 'update',
                                    title: 'Site settings',
                                    changedFields: ['site_name'],
                                    settingsChanges: [
                                        {
                                            field: 'site_name',
                                            before: 'Old name',
                                            after: 'New name',
                                        },
                                        {
                                            field: 'contact_email',
                                            before: null,
                                            after: 'a@example.com',
                                        },
                                    ],
                                }),
                            ],
                        }),
                    ],
                }),
            );
            const group = container.querySelector('fieldset');
            const terms = Array.from(container.querySelectorAll('dt')).map(
                (node) => node.textContent,
            );
            const values = Array.from(container.querySelectorAll('dd')).map(
                (node) => node.textContent,
            );

            expect(group?.querySelector('legend')?.textContent).toBe(
                'Goes live on publish',
            );
            expect(terms[0]).toBe('Site name');
            expect(values).toEqual([
                'Old name => New name',
                'empty => a@example.com',
            ]);
        });

        it.each(['published', 'discarded'] as const)(
            'does not promise a publication on a %s set',
            async (status) => {
                const container = await render(
                    props({
                        conversationId: 'c1',
                        changeSets: [
                            changeSet({
                                status,
                                entries: [
                                    entry({
                                        subjectType: 'site-settings',
                                        operation: 'update',
                                        settingsChanges: [
                                            {
                                                field: 'site_name',
                                                before: 'A',
                                                after: 'B',
                                            },
                                        ],
                                    }),
                                ],
                            }),
                        ],
                    }),
                );

                expect(container.querySelector('legend')?.textContent).toBe(
                    'Settings change',
                );
                expect(text(container)).not.toContain('Goes live on publish');
            },
        );

        it('shows no list for a step of a record', async () => {
            const container = await render(
                props({ conversationId: 'c1', changeSets: [changeSet()] }),
            );

            expect(container.querySelector('dl')).toBeNull();
            expect(container.querySelector('fieldset')).toBeNull();
        });
    });
    describe('home section choice', () => {
        const sections = [
            { id: 4, type: 'hero', enabled: false },
            { id: 5, type: 'faq', enabled: false },
        ];

        it('renders a checkbox for every home section of the set, unchecked', async () => {
            const container = await render(
                props({
                    conversationId: 'c1',
                    changeSets: [changeSet({ homeSections: sections })],
                }),
            );
            const group = container.querySelector('[role="group"]');
            const boxes = Array.from(
                container.querySelectorAll<HTMLButtonElement>(
                    '[role="checkbox"]',
                ),
            );

            expect(group?.getAttribute('aria-labelledby')).not.toBeNull();
            expect(text(container)).toContain(
                'admin.assistant.chat.set.homeSectionsTitle',
            );
            expect(boxes).toHaveLength(2);
            expect(
                boxes.every(
                    (box) => box.getAttribute('aria-checked') === 'false',
                ),
            ).toBe(true);
            expect(
                boxes.every(
                    (box) =>
                        container.querySelector(`label[for="${box.id}"]`) !==
                        null,
                ),
            ).toBe(true);
        });

        it('sends the checked ids when publishing', async () => {
            const container = await render(
                props({
                    conversationId: 'c1',
                    changeSets: [changeSet({ homeSections: sections })],
                }),
            );
            const box = container.querySelector<HTMLButtonElement>(
                '[role="checkbox"][value="5"]',
            );

            await act(async () => {
                box?.click();
            });

            const publish = Array.from(
                container.querySelectorAll('button'),
            ).find(
                (button) =>
                    button.textContent === 'admin.assistant.chat.set.publish',
            );

            await act(async () => {
                publish?.click();
            });

            const confirm = Array.from(
                document.querySelectorAll('button'),
            ).find(
                (button) =>
                    button.textContent ===
                    'admin.assistant.chat.set.publishConfirm',
            );

            await act(async () => {
                confirm?.click();
            });

            expect(posts[0]?.url).toBe('/admin/change-sets/9/publish');
            expect(posts[0]?.data).toEqual({ enable_home_sections: [5] });
        });

        it('shows no section list when the set has none', async () => {
            const container = await render(
                props({ conversationId: 'c1', changeSets: [changeSet()] }),
            );

            expect(container.querySelector('[role="group"]')).toBeNull();
            expect(text(container)).not.toContain(
                'admin.assistant.chat.set.homeSectionsTitle',
            );
        });
    });
});
