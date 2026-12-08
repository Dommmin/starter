import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { I18nProvider } from '@/i18n';
import AdminCommentsIndex from './index';

const props = {
    items: [
        {
            id: 7,
            body: 'Waiting words',
            authorName: null,
            articleTitle: 'Hello',
            articleUrl: '/articles/hello',
            locale: 'en',
            status: 'pending',
            isReply: true,
            createdAt: '2026-01-01T00:00:00Z',
        },
    ],
    pagination: { page: 1, totalPages: 1, total: 1, perPage: 10 },
    filters: {
        search: '',
        status: 'pending',
        sort: 'created_at',
        direction: 'desc',
    },
    can: { moderate: true, delete: true },
};

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props }),
    router: {
        get: vi.fn(),
        visit: vi.fn(),
        patch: vi.fn(),
        delete: vi.fn(),
        on: () => () => {},
    },
    Head: ({ children }: { children?: ReactNode }) => <>{children}</>,
    Link: ({
        href,
        children,
        ...props
    }: {
        href: string | { url: string };
        children: ReactNode;
        [key: string]: unknown;
    }) => {
        const targetHref = typeof href === 'string' ? href : href.url;
        return (
            <a href={targetHref} {...props}>
                {children}
            </a>
        );
    },
}));

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

const mountedRoots: Root[] = [];

const initialPage = {
    props: {
        i18n: {
            area: 'admin',
            locale: 'en',
            defaultLocale: 'en',
            messages: {},
            fallback: 'en',
            dir: 'ltr',
            availableLocales: [],
        },
    },
} as unknown as Page<PageProps & SharedPageProps>;

async function render(node: ReactNode): Promise<HTMLElement> {
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    mountedRoots.push(root);

    await act(async () => {
        root.render(
            <I18nProvider initialPage={initialPage}>{node}</I18nProvider>,
        );
    });

    return container;
}

afterEach(async () => {
    props.can = { moderate: true, delete: true };
    await act(async () => {
        mountedRoots.splice(0).forEach((root) => root.unmount());
    });
    document.body.replaceChildren();
    vi.unstubAllGlobals();
});

async function openActions(container: HTMLElement): Promise<string> {
    const trigger = container.querySelector<HTMLButtonElement>(
        'button[aria-label="admin.comments.actionsFor"]',
    );
    expect(trigger).not.toBeNull();

    await act(async () => {
        trigger?.dispatchEvent(
            new MouseEvent('pointerdown', { bubbles: true, button: 0 }),
        );
    });

    return document.querySelector('[role="menu"]')?.textContent ?? '';
}

describe('AdminCommentsIndex', () => {
    it('names the row actions and marks a reply from a removed account', async () => {
        const container = await render(<AdminCommentsIndex />);

        expect(container.textContent).toContain(
            'admin.comments.reply: Waiting words',
        );
        expect(container.textContent).toContain(
            'admin.comments.removedAccount',
        );

        const menu = await openActions(container);
        expect(menu).toContain('admin.comments.approve');
        expect(menu).toContain('admin.comments.hide');
        expect(menu).toContain('admin.comments.delete');
    });

    it('offers a viewer no moderation actions', async () => {
        props.can = { moderate: false, delete: false };
        const container = await render(<AdminCommentsIndex />);

        const menu = await openActions(container);
        expect(menu).toContain('admin.comments.open');
        expect(menu).not.toContain('admin.comments.approve');
        expect(menu).not.toContain('admin.comments.delete');
    });
});
