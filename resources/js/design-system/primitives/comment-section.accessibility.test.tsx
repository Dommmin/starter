import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { CommentSection } from './comment-section';

const post = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const react = await import('react');

    return {
        Link: ({ href, children }: { href: string; children: string }) =>
            react.createElement('a', { href }, children),
        router: { get: vi.fn(), delete: vi.fn() },
        usePage: () => ({ url: '/articles/hello', props: {} }),
        useForm: (initial: Record<string, unknown>) => {
            const [data, setAll] = react.useState(initial);

            return {
                data,
                errors: {},
                processing: false,
                setData: (key: string, value: unknown) =>
                    setAll((current) => ({ ...current, [key]: value })),
                transform: vi.fn(),
                post,
            };
        },
    };
});

vi.mock('@/i18n', () => ({
    useTranslation: () => ({
        t: (key: string) => key,
        formatDate: (value: string) => value,
    }),
}));

const base: App.Data.Comments.ArticleCommentsData = {
    items: [
        {
            id: 1,
            authorName: 'Ada',
            body: 'First',
            createdAt: '2026-12-08T10:00:00+00:00',
            state: 'visible',
            deleteUrl: null,
            reactions: null,
            replies: [
                {
                    id: 2,
                    authorName: null,
                    body: null,
                    createdAt: '2026-12-08T11:00:00+00:00',
                    state: 'deleted',
                    deleteUrl: null,
                    replies: [],
                    reactions: null,
                },
            ],
        },
    ],
    total: 1,
    batches: 1,
    hasMore: false,
    open: true,
    canPost: true,
    loginUrl: null,
    registerUrl: null,
    verifyUrl: null,
    storeUrl: '/articles/hello/comments',
    participantsUrl: '/articles/hello/comments/participants',
};

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

const mountedRoots: Root[] = [];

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

function button(container: HTMLElement, name: string) {
    return [...container.querySelectorAll('button')].find(
        (element) => element.textContent === name,
    );
}

async function click(element: HTMLElement | undefined) {
    await act(async () => {
        element!.click();
    });
}

async function type(field: HTMLTextAreaElement, value: string) {
    await act(async () => {
        Object.getOwnPropertyDescriptor(
            HTMLTextAreaElement.prototype,
            'value',
        )!.set!.call(field, value);
        field.dispatchEvent(new Event('input', { bubbles: true }));
    });
}

/** Text of the label element tied to each textarea. */
function fieldLabels(container: HTMLElement) {
    return [...container.querySelectorAll('textarea')].map(
        (field) =>
            container.querySelector(`label[for="${field.id}"]`)?.textContent,
    );
}

afterEach(async () => {
    await act(async () => {
        mountedRoots.splice(0).forEach((root) => root.unmount());
    });
    document.body.innerHTML = '';
    vi.unstubAllGlobals();
});

describe('CommentSection', () => {
    it('opens a labelled reply form next to the answered comment', async () => {
        const container = await render(<CommentSection comments={base} />);

        expect(container.textContent).toContain('comments.deleted');
        await click(button(container, 'comments.reply'));

        expect(fieldLabels(container)).toEqual([
            'comments.label*',
            'comments.replyingTo*',
        ]);
    });

    it('suggests participants after @ and inserts the chosen name', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn().mockResolvedValue({
                ok: true,
                json: () => Promise.resolve([{ id: 7, name: 'Ada Lovelace' }]),
            }),
        );
        const container = await render(<CommentSection comments={base} />);
        const field = container.querySelector('textarea')!;

        await type(field, 'Hi @Ad');
        await vi.waitFor(() =>
            expect(button(container, '@Ada Lovelace')).toBeDefined(),
        );
        await click(button(container, '@Ada Lovelace'));

        expect(field.value).toBe('Hi @Ada Lovelace ');
    });

    it('explains a refused submit in the form and keeps the text', async () => {
        post.mockImplementationOnce((_url, options) => {
            expect(options.onHttpException({ status: 429 })).toBe(false);
        });
        const container = await render(<CommentSection comments={base} />);
        const field = container.querySelector('textarea')!;

        await type(field, 'One too many');
        await click(button(container, 'comments.submit'));

        expect(container.textContent).toContain('comments.tooManyAttempts');
        expect(field.value).toBe('One too many');
    });

    it('offers sign in instead of a form to a guest', async () => {
        const container = await render(
            <CommentSection
                comments={{
                    ...base,
                    canPost: false,
                    storeUrl: null,
                    participantsUrl: null,
                    loginUrl: '/login',
                }}
            />,
        );

        expect(container.querySelector('textarea')).toBeNull();
        expect(container.querySelector('a[href="/login"]')).not.toBeNull();
        expect(button(container, 'comments.reply')).toBeUndefined();
    });
});
