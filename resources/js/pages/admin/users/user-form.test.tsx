import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { I18nProvider } from '@/i18n';
import { UserForm } from './user-form';

const deleteMock = vi.hoisted(() => vi.fn());
let pageErrors: Record<string, string> = {};

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: { errors: pageErrors } }),
    useForm: (initial: Record<string, string>) => ({
        data: initial,
        errors: {},
        isDirty: false,
        processing: false,
        setData: vi.fn(),
        setDefaults: vi.fn(),
        transform: vi.fn(),
        submit: vi.fn(),
    }),
    router: { visit: vi.fn(), delete: deleteMock, on: () => () => {} },
    Link: ({ children }: { children: ReactNode }) => <a>{children}</a>,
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

afterEach(async () => {
    await act(async () => {
        mountedRoots.splice(0).forEach((root) => root.unmount());
    });
    document.body.replaceChildren();
    pageErrors = {};
    deleteMock.mockReset();
});

describe('UserForm', () => {
    it('offers no role and the roles the server allows, nothing else', async () => {
        const container = document.createElement('div');
        document.body.append(container);
        const root = createRoot(container);
        mountedRoots.push(root);

        await act(async () => {
            root.render(
                <I18nProvider initialPage={initialPage}>
                    <UserForm
                        editor={{
                            user: {
                                id: null,
                                updatedAt: null,
                                name: '',
                                email: '',
                                role: null,
                                emailVerified: false,
                                twoFactorEnabled: false,
                            },
                            can: { delete: false, changeRole: true },
                            roles: [{ value: 'shop', label: 'Shop assistant' }],
                        }}
                    />
                </I18nProvider>,
            );
        });

        const label = Array.from(container.querySelectorAll('label')).find(
            (node) => node.textContent?.startsWith('admin.users.fields.role'),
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
        ).toEqual(['admin.users.role.none', 'Shop assistant']);
    });

    it('closes the question before the answer and shows a refusal of the repeated request', async () => {
        const container = document.createElement('div');
        document.body.append(container);
        const root = createRoot(container);
        mountedRoots.push(root);
        const show = () =>
            act(async () => {
                root.render(
                    <I18nProvider initialPage={initialPage}>
                        <UserForm
                            editor={{
                                user: {
                                    id: 7,
                                    updatedAt: '2026-01-01T00:00:00+00:00',
                                    name: 'Anna Nowak',
                                    email: 'anna@example.test',
                                    role: 'admin',
                                    emailVerified: true,
                                    twoFactorEnabled: false,
                                },
                                can: { delete: true, changeRole: true },
                                roles: [],
                            }}
                        />
                    </I18nProvider>,
                );
            });
        const press = (label: string) =>
            act(async () => {
                Array.from(document.querySelectorAll('button'))
                    .find((button) => button.textContent === label)
                    ?.click();
            });

        await show();
        await press('admin.users.delete');
        expect(document.querySelector('[role="dialog"]')).not.toBeNull();
        await press('admin.users.deleteConfirm');

        expect(deleteMock).toHaveBeenCalledOnce();
        expect(document.querySelector('[role="dialog"]')).toBeNull();

        // The password prompt repeats the request without its callbacks; the
        // refusal comes back only with the page.
        pageErrors = { user: 'This is the last administrator.' };
        await show();

        expect(container.textContent).toContain(
            'This is the last administrator.',
        );
    });
});
