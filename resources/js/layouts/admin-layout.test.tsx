import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { I18nProvider } from '@/i18n';
import type { UserRole } from '@/types/auth';
import AdminLayout from './admin-layout';

const page: { url: string; props: Record<string, unknown> } = {
    url: '/admin',
    props: {},
};

vi.mock('@inertiajs/react', () => ({
    usePage: () => page,
    router: {
        on: () => () => {},
        visit: () => {},
        flushAll: () => {},
        patch: () => {},
    },
    Link: ({
        href,
        children,
        prefetch: _prefetch,
        as: _as,
        ...props
    }: {
        href: string | { url: string };
        children: ReactNode;
        prefetch?: boolean;
        as?: string;
        [key: string]: unknown;
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...props}>
            {children}
        </a>
    ),
}));

vi.mock('@/hooks/use-admin-search', () => ({
    useAdminSearch: () => undefined,
}));
vi.mock('@/hooks/use-notification-center', () => ({
    useNotificationCenter: () => undefined,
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

function entry(
    id: string,
    label: string,
    href: string,
    children: App.Data.Admin.Menu.AdminMenuItemData[] = [],
    searchOnly = false,
): App.Data.Admin.Menu.AdminMenuItemData {
    return {
        id,
        label,
        href,
        icon: 'boxes',
        keywords: [],
        searchOnly,
        children,
    };
}

const adminMenu = {
    groups: [
        {
            id: 'dashboard',
            label: null,
            defaultOpen: false,
            items: [entry('dashboard', 'Dashboard', '/admin')],
        },
        {
            id: 'seo',
            label: 'SEO',
            defaultOpen: true,
            items: [
                entry('redirects', 'Redirects', '/admin/redirects', [
                    entry('not-found', 'Not found', '/admin/redirects/404'),
                    entry(
                        'section',
                        'Only searched',
                        '/admin/redirects#section-a',
                        [],
                        true,
                    ),
                ]),
            ],
        },
    ],
    footer: [entry('trash', 'Trash', '/admin/trash')],
};

async function render(
    url: string,
    props: Record<string, unknown> = { adminMenu },
    role: UserRole | null = 'admin',
): Promise<HTMLElement> {
    page.url = url;
    page.props = {
        auth: {
            user: { name: 'Anna', email: 'anna@example.test', role },
        },
        ...props,
    };

    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    mountedRoots.push(root);

    await act(async () => {
        root.render(
            <I18nProvider initialPage={initialPage}>
                <AdminLayout>
                    <h1>Screen</h1>
                </AdminLayout>
            </I18nProvider>,
        );
    });

    return container.querySelector('aside') as HTMLElement;
}

function links(sidebar: HTMLElement): (string | null)[] {
    return Array.from(sidebar.querySelectorAll('nav a')).map(
        (link) => link.textContent,
    );
}

function currentLinks(sidebar: HTMLElement): (string | null)[] {
    return Array.from(sidebar.querySelectorAll('[aria-current="page"]')).map(
        (link) => link.getAttribute('href'),
    );
}

beforeEach(() => window.localStorage.clear());

afterEach(async () => {
    await act(async () => {
        mountedRoots.splice(0).forEach((root) => root.unmount());
    });
    document.body.replaceChildren();
});

describe('AdminLayout', () => {
    it('renders the menu it receives', async () => {
        const sidebar = await render('/admin?page=2');

        expect(links(sidebar)).toEqual(['Dashboard', 'Redirects']);
        expect(
            sidebar.querySelector('[role="group"] button')?.textContent,
        ).toBe('SEO');
        expect(
            sidebar.querySelector('a[href="/admin/trash"]')?.textContent,
        ).toBe('Trash');
        expect(currentLinks(sidebar)).toEqual(['/admin']);
    });

    it.each([
        ['/admin/redirects', '/admin/redirects'],
        ['/admin/redirects/7/edit', '/admin/redirects'],
        ['/admin/redirects/404?q=a#top', '/admin/redirects/404'],
    ])('marks only the most specific entry on %s', async (url, expected) => {
        const sidebar = await render(url);

        expect(currentLinks(sidebar)).toEqual([expected]);
    });

    it('does not take the dashboard for the parent of an unlisted page', async () => {
        const sidebar = await render('/admin/unlisted');

        expect(currentLinks(sidebar)).toEqual([]);
    });

    it('finds a menu entry in the palette by its keywords', async () => {
        await render('/admin', {
            adminMenu: {
                groups: [],
                footer: [
                    {
                        ...entry('trash', 'Trash', '/admin/trash'),
                        keywords: ['deleted'],
                    },
                ],
            },
        });
        await act(async () => {
            document.dispatchEvent(
                new KeyboardEvent('keydown', { key: 'k', ctrlKey: true }),
            );
        });

        const input =
            document.querySelector<HTMLInputElement>('[role="combobox"]')!;
        await act(async () => {
            Object.getOwnPropertyDescriptor(
                HTMLInputElement.prototype,
                'value',
            )!.set!.call(input, 'deleted');
            input.dispatchEvent(new Event('input', { bubbles: true }));
        });

        expect(
            Array.from(document.querySelectorAll('[role="option"]')).map(
                (option) => option.textContent,
            ),
        ).toEqual(['Trash']);
    });

    it('renders an empty menu when the page shares none', async () => {
        const sidebar = await render('/admin', {});

        expect(links(sidebar)).toEqual([]);
        expect(sidebar.querySelector('[aria-current="page"]')).toBeNull();
    });

    it.each(['admin', 'editor', 'viewer'] as const)(
        'names the %s role in the user menu',
        async (role) => {
            await render('/admin', { adminMenu }, role);

            expect(document.querySelector('header')?.textContent).toContain(
                `admin.users.role.${role}`,
            );
        },
    );

    it('shows no role label to an account without a role', async () => {
        await render('/admin', { adminMenu }, null);

        expect(document.querySelector('header')?.textContent).not.toContain(
            'admin.users.role',
        );
    });
});
