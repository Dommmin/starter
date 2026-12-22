import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { I18nProvider } from '@/i18n';
import AdminNewsletterIndex from './index';

let props: Record<string, unknown> = {};

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props }),
    router: {
        get: vi.fn(),
        delete: vi.fn(),
        visit: vi.fn(),
        on: () => () => {},
    },
    Head: ({ children }: { children?: ReactNode }) => <>{children}</>,
    Link: ({
        href,
        children,
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => <a href={typeof href === 'string' ? href : href.url}>{children}</a>,
}));

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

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

const mountedRoots: Root[] = [];

async function render(): Promise<HTMLElement> {
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    mountedRoots.push(root);

    await act(async () => {
        root.render(
            <I18nProvider initialPage={initialPage}>
                <AdminNewsletterIndex />
            </I18nProvider>,
        );
    });

    return container;
}

afterEach(() => {
    for (const root of mountedRoots.splice(0)) {
        act(() => root.unmount());
    }
    document.body.innerHTML = '';
});

const links = (container: HTMLElement) =>
    Array.from(container.querySelectorAll('a')).map((link) => link.textContent);

function makeProps(allowed: boolean) {
    return {
        items: [
            {
                id: 3,
                email: 'reader@example.com',
                locale: 'en',
                status: 'active',
                source: null,
                createdAt: '2026-10-10T08:00:00Z',
            },
        ],
        pagination: { page: 1, totalPages: 1, total: 1, perPage: 15 },
        filters: {
            search: '',
            sort: 'created_at',
            direction: 'desc',
            status: 'all',
        },
        can: { export: allowed, updateSettings: allowed, delete: allowed },
    };
}

describe('AdminNewsletterIndex', () => {
    it('offers export, settings and deleting with the abilities', async () => {
        props = makeProps(true);
        const container = await render();

        expect(links(container)).toContain('admin.newsletter.export');
        expect(links(container)).toContain('admin.newsletter.settings');
        expect(
            container.querySelectorAll('button[aria-haspopup="menu"]'),
        ).toHaveLength(1);
    });

    it('offers none of them without the abilities', async () => {
        props = makeProps(false);
        const container = await render();

        expect(container.textContent).toContain('reader@example.com');
        expect(container.textContent).not.toContain('admin.newsletter.export');
        expect(container.textContent).not.toContain(
            'admin.newsletter.settings',
        );
        expect(
            container.querySelectorAll('button[aria-haspopup="menu"]'),
        ).toHaveLength(0);
    });
});
