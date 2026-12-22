import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { I18nProvider } from '@/i18n';
import AdminProjectsIndex from './index';

type IndexProps = App.Data.Admin.Projects.ProjectIndexData;

const getMock = vi.fn();

let pageProps: IndexProps;

function makeProps(can: IndexProps['can']): IndexProps {
    return {
        items: [
            {
                id: 7,
                name: 'First name',
                slug: 'first-record',
                published: true,
                createdAt: '2026-09-01T10:00:00Z',
                updatedAt: '2026-09-01T10:00:00Z',
            },
            {
                id: 8,
                name: 'Second name',
                slug: 'second-record',
                published: false,
                createdAt: '2026-09-01T10:00:00Z',
                updatedAt: '2026-09-01T10:00:00Z',
            },
        ],
        pagination: { page: 1, totalPages: 1, total: 2, perPage: 15 },
        filters: {
            search: '',
            sort: 'created_at',
            direction: 'desc',
        },
        can,
    };
}

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: pageProps }),
    router: {
        get: (...args: unknown[]) => getMock(...args),
        delete: vi.fn(),
        visit: vi.fn(),
        on: () => () => {},
    },
    Head: ({ children }: { children?: ReactNode }) => <>{children}</>,
    Link: ({
        href,
        children,
        prefetch: _prefetch,
        ...props
    }: {
        href: string | { url: string };
        children: ReactNode;
        prefetch?: boolean;
        [key: string]: unknown;
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...props}>
            {children}
        </a>
    ),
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

async function render(): Promise<HTMLElement> {
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    mountedRoots.push(root);

    await act(async () => {
        root.render(
            <I18nProvider initialPage={initialPage}>
                <AdminProjectsIndex />
            </I18nProvider>,
        );
    });

    return container;
}

async function unmountAll() {
    await act(async () => {
        mountedRoots.splice(0).forEach((root) => root.unmount());
    });
    document.body.replaceChildren();
}

afterEach(async () => {
    getMock.mockClear();
    await unmountAll();
});

async function menuLabels(container: HTMLElement, label: string) {
    const trigger = container.querySelector<HTMLButtonElement>(
        `button[aria-label="${label}"]`,
    );

    await act(async () => {
        trigger?.dispatchEvent(
            new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }),
        );
    });

    return Array.from(document.querySelectorAll('[role="menuitem"]')).map(
        (item) => item.textContent,
    );
}

describe('AdminProjectsIndex', () => {
    it('renders a captioned table whose first column links to the editor', async () => {
        pageProps = makeProps({ create: true, update: true, delete: true });
        const container = await render();

        expect(container.querySelector('table caption')?.textContent).toBe(
            'admin.projects.tableCaption',
        );
        const editLink = Array.from(container.querySelectorAll('a')).find(
            (link) => link.textContent === 'First name',
        );
        expect(editLink?.getAttribute('href')).toBe('/admin/projects/7/edit');
    });

    it('offers the create action and row menus only with the abilities', async () => {
        pageProps = makeProps({ create: true, update: true, delete: true });
        let container = await render();

        const createLink = Array.from(container.querySelectorAll('a')).find(
            (link) => link.textContent === 'admin.projects.create',
        );
        expect(createLink?.getAttribute('href')).toBe('/admin/projects/create');
        expect(
            container.querySelectorAll(
                'button[aria-label="admin.projects.rowActionsLabel"]',
            ),
        ).toHaveLength(2);

        await unmountAll();

        pageProps = makeProps({ create: false, update: false, delete: false });
        container = await render();

        expect(container.textContent).not.toContain('admin.projects.create');
    });

    it('shows plain names and no edit action when records cannot be changed', async () => {
        pageProps = makeProps({ create: false, update: false, delete: false });
        let container = await render();

        expect(container.textContent).toContain('First name');
        expect(
            Array.from(container.querySelectorAll('a')).map(
                (link) => link.textContent,
            ),
        ).not.toContain('First name');
        expect(
            container.querySelectorAll('button[aria-haspopup="menu"]'),
        ).toHaveLength(0);

        await unmountAll();

        pageProps = makeProps({ create: false, update: false, delete: true });
        container = await render();

        expect(
            await menuLabels(container, 'admin.projects.rowActionsLabel'),
        ).toEqual(['admin.projects.actionDelete']);
    });

    it('offers the order screen only to accounts that may reorder', async () => {
        const hrefs = (container: HTMLElement) =>
            Array.from(container.querySelectorAll('a')).map((link) =>
                link.getAttribute('href'),
            );

        pageProps = makeProps({ create: false, update: true, delete: false });
        expect(hrefs(await render())).toContain('/admin/projects/order');

        await unmountAll();

        pageProps = makeProps({ create: false, update: false, delete: false });
        expect(hrefs(await render())).not.toContain('/admin/projects/order');
    });
});
