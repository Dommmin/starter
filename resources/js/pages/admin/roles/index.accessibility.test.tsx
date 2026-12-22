import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { I18nProvider } from '@/i18n';
import AdminRolesIndex from './index';

type Row = App.Data.Admin.Roles.RoleRowData;

const visitMock = vi.fn();
const deleteMock = vi.fn();
let pageErrors: Record<string, string> = {};

function row(overrides: Partial<Row>): Row {
    return {
        id: 1,
        name: 'admin',
        label: 'Administrator',
        builtIn: true,
        usersCount: 1,
        can: { update: false, delete: false, copy: true },
        ...overrides,
    };
}

const custom = {
    builtIn: false,
    can: { update: true, delete: true, copy: true },
} satisfies Partial<Row>;

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({
        props: {
            items: [
                row({}),
                row({ ...custom, id: 5, name: 'Shop', label: 'Shop' }),
                row({
                    ...custom,
                    id: 6,
                    name: 'Blog',
                    label: 'Blog',
                    usersCount: 0,
                }),
                row({
                    id: 7,
                    label: 'Broad',
                    can: { update: false, delete: false, copy: false },
                }),
            ],
            can: { create: true },
            errors: pageErrors,
        },
    }),
    router: {
        visit: (...args: unknown[]) => visitMock(...args),
        delete: (...args: unknown[]) => deleteMock(...args),
        on: () => () => {},
    },
    Head: () => null,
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
            messages: {
                admin: { roles: { rowActionsLabel: 'Actions :name' } },
            },
            fallback: 'en',
            dir: 'ltr',
            availableLocales: [],
        },
    },
} as unknown as Page<PageProps & SharedPageProps>;

let root: Root;

async function render(): Promise<HTMLElement> {
    const container = document.createElement('div');
    document.body.append(container);
    root = createRoot(container);

    await act(async () => {
        root.render(
            <I18nProvider initialPage={initialPage}>
                <AdminRolesIndex />
            </I18nProvider>,
        );
    });

    return container;
}

afterEach(async () => {
    await act(async () => root.unmount());
    document.body.replaceChildren();
    pageErrors = {};
});

async function menu(container: HTMLElement, name: string) {
    await act(async () => {
        container
            .querySelector(`button[aria-label="Actions ${name}"]`)!
            .dispatchEvent(
                new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }),
            );
    });

    return Array.from(document.querySelectorAll('[role="menuitem"]')).map(
        (item) => item.textContent,
    );
}

describe('AdminRolesIndex', () => {
    it('lets a built-in role be viewed and copied only', async () => {
        const container = await render();

        expect(container.textContent).toContain('admin.roles.builtIn');
        expect(await menu(container, 'Administrator')).toEqual([
            'admin.roles.actionView',
            'admin.roles.actionCopy',
        ]);
    });

    it('offers no copy of a role the actor cannot copy', async () => {
        const container = await render();

        expect(await menu(container, 'Broad')).toEqual([
            'admin.roles.actionView',
        ]);
    });

    it('says next to a role in use why it cannot be deleted', async () => {
        const container = await render();

        expect(
            container.textContent?.split('admin.roles.inUseHint'),
        ).toHaveLength(2);
        expect(await menu(container, 'Shop')).toEqual([
            'admin.roles.actionEdit',
            'admin.roles.actionCopy',
        ]);
    });

    it('offers the deletion of an unused role', async () => {
        const container = await render();

        expect(await menu(container, 'Blog')).toContain(
            'admin.roles.actionDelete',
        );
    });

    it('closes the question before the server answers', async () => {
        const container = await render();
        await menu(container, 'Blog');
        await act(async () => {
            Array.from(
                document.querySelectorAll<HTMLElement>('[role="menuitem"]'),
            )
                .find(
                    (item) => item.textContent === 'admin.roles.actionDelete',
                )!
                .click();
        });
        // ActionMenu acts once the menu gives the focus back, in a timer.
        await act(async () => {
            await new Promise((resolve) => setTimeout(resolve, 0));
        });
        await act(async () => {
            Array.from(document.querySelectorAll('button'))
                .find(
                    (item) => item.textContent === 'admin.roles.deleteConfirm',
                )!
                .click();
        });

        // The password prompt repeats the request without its callbacks.
        expect(deleteMock).toHaveBeenCalledOnce();
        expect(document.querySelector('[role="dialog"]')).toBeNull();
    });

    it('shows why the server refused the deletion', async () => {
        pageErrors = { role: 'Two accounts use this role.' };
        const container = await render();

        expect(container.textContent).toContain('Two accounts use this role.');
    });
});
