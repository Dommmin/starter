import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { I18nProvider } from '@/i18n';
import AdminUsersIndex from './index';

const getMock = vi.fn();
const deleteMock = vi.fn();

let can = { create: true };
let rowCan = { update: true, delete: true };
let pageErrors: Record<string, string> = {};

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({
        props: {
            items: [
                {
                    id: 1,
                    name: 'Ada Lovelace',
                    email: 'ada@example.com',
                    role: 'shop',
                    roleLabel: 'Shop assistant',
                    verified: true,
                    isSelf: false,
                    createdAt: '2026-01-01T00:00:00Z',
                    can: rowCan,
                },
            ],
            pagination: { page: 1, totalPages: 1, total: 1, perPage: 10 },
            filters: {
                search: 'ada',
                verified: 'verified',
                sort: 'created_at',
                direction: 'desc',
            },
            roleOptions: [
                { value: 'admin', label: 'Administrator' },
                { value: 'shop', label: 'Shop assistant' },
            ],
            can,
            errors: pageErrors,
        },
    }),
    router: {
        get: (...args: unknown[]) => getMock(...args),
        visit: vi.fn(),
        delete: (...args: unknown[]) => deleteMock(...args),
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
    getMock.mockClear();
    deleteMock.mockClear();
    pageErrors = {};
    await act(async () => {
        mountedRoots.splice(0).forEach((root) => root.unmount());
    });
    document.body.replaceChildren();
    vi.unstubAllGlobals();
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

describe('AdminUsersIndex', () => {
    it('shows the e-mail on the mobile card, where admins tell users apart', async () => {
        vi.stubGlobal(
            'matchMedia',
            vi.fn((query: string) => ({
                matches: true,
                media: query,
                addEventListener: vi.fn(),
                removeEventListener: vi.fn(),
            })),
        );
        const container = await render(<AdminUsersIndex />);

        const card = container.querySelector('li > article');
        expect(card).not.toBeNull();
        expect(card?.querySelector('dd')?.textContent).toBe('ada@example.com');
    });

    it('clears search and verified filters back to their defaults', async () => {
        const container = await render(<AdminUsersIndex />);

        const clearButton = Array.from(
            container.querySelectorAll('button'),
        ).find((button) => button.textContent === 'admin.users.clearFilters');

        await act(async () => {
            clearButton?.click();
        });

        expect(getMock).toHaveBeenCalledTimes(1);
        const [, params] = getMock.mock.calls[0] as [
            string,
            Record<string, unknown>,
        ];
        expect(params).toMatchObject({
            search: '',
            verified: 'all',
            sort: 'created_at',
            direction: 'desc',
            page: 1,
        });
    });

    it('toggles the sort direction and serializes it into the request', async () => {
        const container = await render(<AdminUsersIndex />);

        const nameHeaderButton = Array.from(
            container.querySelectorAll('button'),
        ).find((button) =>
            button.textContent?.includes('admin.users.columnName'),
        );

        await act(async () => {
            nameHeaderButton?.click();
        });

        expect(getMock).toHaveBeenCalledTimes(1);
        const [, params] = getMock.mock.calls[0] as [
            string,
            Record<string, unknown>,
        ];
        expect(params).toMatchObject({
            sort: 'name',
            direction: 'asc',
            page: 1,
        });
    });

    it('serializes a new search term into the request after the debounce', async () => {
        vi.useFakeTimers();
        const container = await render(<AdminUsersIndex />);

        const searchInput = container.querySelector<HTMLInputElement>(
            'input[type="search"]',
        )!;
        const setNativeValue = (element: HTMLInputElement, next: string) => {
            Object.getOwnPropertyDescriptor(
                window.HTMLInputElement.prototype,
                'value',
            )!.set!.call(element, next);
        };

        await act(async () => {
            setNativeValue(searchInput, 'grace');
            searchInput.dispatchEvent(new Event('input', { bubbles: true }));
        });

        await act(async () => {
            vi.advanceTimersByTime(300);
        });

        expect(getMock).toHaveBeenCalledTimes(1);
        const [, params] = getMock.mock.calls[0] as [
            string,
            Record<string, unknown>,
        ];
        expect(params).toMatchObject({
            search: 'grace',
            verified: 'verified',
            page: 1,
        });

        vi.useRealTimers();
    });

    it('offers editing and deleting only with the abilities', async () => {
        can = { create: false };
        rowCan = { update: false, delete: false };
        const container = await render(<AdminUsersIndex />);

        expect(
            await menuLabels(container, 'admin.users.rowActionsLabel'),
        ).toEqual([
            'admin.users.actionCopyEmail',
            'admin.users.actionEmailUser',
        ]);
    });

    it('offers the filter exactly the roles the server sends', async () => {
        const container = await render(<AdminUsersIndex />);
        const label = Array.from(container.querySelectorAll('label')).find(
            (node) => node.textContent === 'admin.users.filterRoleLabel',
        );
        const trigger = container.querySelector<HTMLButtonElement>(
            `[id="${label?.htmlFor}"]`,
        );

        await act(async () => {
            trigger?.focus();
            trigger?.dispatchEvent(
                new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }),
            );
        });

        expect(
            Array.from(document.querySelectorAll('[role="option"]')).map(
                (option) => option.textContent,
            ),
        ).toEqual([
            'admin.users.filterRoleAll',
            'admin.users.role.none',
            'Administrator',
            'Shop assistant',
        ]);
    });

    it('shows the role of an account as the server labels it', async () => {
        const container = await render(<AdminUsersIndex />);

        expect(container.querySelector('tbody')?.textContent).toContain(
            'Shop assistant',
        );
        expect(container.querySelector('tbody')?.textContent).not.toContain(
            'admin.users.role',
        );
    });

    it.each([
        { allowed: { update: true, delete: false }, action: 'actionEdit' },
        { allowed: { update: false, delete: true }, action: 'actionDelete' },
    ])('offers only $action when only that is allowed', async (row) => {
        rowCan = row.allowed;
        const container = await render(<AdminUsersIndex />);

        expect(
            (await menuLabels(container, 'admin.users.rowActionsLabel')).filter(
                (label) => /action(Edit|Delete)$/.test(label ?? ''),
            ),
        ).toEqual([`admin.users.${row.action}`]);
    });

    it('closes the question before the server answers', async () => {
        rowCan = { update: true, delete: true };
        const container = await render(<AdminUsersIndex />);
        await menuLabels(container, 'admin.users.rowActionsLabel');

        await act(async () => {
            Array.from(
                document.querySelectorAll<HTMLElement>('[role="menuitem"]'),
            )
                .find((item) => item.textContent === 'admin.users.actionDelete')
                ?.click();
        });
        // ActionMenu acts once the menu gives the focus back, in a timer.
        await act(async () => {
            await new Promise((resolve) => setTimeout(resolve, 0));
        });
        expect(document.querySelector('[role="dialog"]')).not.toBeNull();

        await act(async () => {
            Array.from(document.querySelectorAll('button'))
                .find(
                    (item) => item.textContent === 'admin.users.deleteConfirm',
                )
                ?.click();
        });

        // The password prompt repeats the request without its callbacks.
        expect(deleteMock).toHaveBeenCalledOnce();
        expect(document.querySelector('[role="dialog"]')).toBeNull();
    });

    it('shows why the server refused the deletion', async () => {
        pageErrors = { user: 'This is the last administrator.' };
        const container = await render(<AdminUsersIndex />);

        expect(container.textContent).toContain(
            'This is the last administrator.',
        );
    });
});
