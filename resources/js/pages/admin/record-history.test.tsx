import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { I18nProvider } from '@/i18n';
import { RecordHistory } from '@/components/admin/record-history';

let pageProps: Record<string, unknown> = {};

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: pageProps }),
    router: { on: () => () => {} },
    Link: ({ children }: { children: unknown }) => <a>{children as string}</a>,
}));

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

const initialPage = {
    props: {
        i18n: {
            area: 'admin',
            locale: 'pl',
            defaultLocale: 'pl',
            messages: {
                admin: {
                    history: {
                        entry: ':actor · :action',
                        fields: 'Zmienione pola: :fields',
                        change: ':field: :old → :new',
                        changedOnly: ':field: zmieniono',
                        restored: 'Przywrócono wersję #:revision',
                        permissions: ':field (:changes)',
                        permissionsAdded: 'nadano: :list',
                        permissionsRemoved: 'odebrano: :list',
                    },
                    revisions: {
                        diff: {
                            fields: {
                                name: 'Nazwa',
                                body: 'Treść',
                                published: 'Opublikowany',
                                revision: 'Wersja',
                                permissions: { tags: 'Uprawnienia: Tagi' },
                            },
                        },
                    },
                    roles: {
                        abilities: { create: 'Dodawanie', delete: 'Usuwanie' },
                    },
                },
                answers: { yes: 'Tak', no: 'Nie' },
            },
            fallback: 'pl',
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
                <RecordHistory />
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
    pageProps = {};
});

describe('RecordHistory', () => {
    it('renders nothing without a shared history', async () => {
        const container = await render();

        expect(container.textContent).toBe('');
    });

    it('lists entries with the changed field names', async () => {
        pageProps = {
            recordHistory: {
                limit: 10,
                entries: [
                    {
                        id: 3,
                        createdAt: '2026-10-16T09:00:00+00:00',
                        actorName: 'Ada',
                        action: 'article.updated',
                        subjectType: 'article',
                        subjectId: 1,
                        changedFields: ['en.title', 'en.slug'],
                        changes: [],
                    },
                ],
            },
        };

        const container = await render();

        expect(container.querySelector('section h2')).not.toBeNull();
        expect(container.querySelectorAll('li')).toHaveLength(1);
        expect(container.textContent).toContain('Ada');
        expect(container.textContent).toContain('en.title, en.slug');
    });

    it('shows the old and the new value of a field and only the fact of a redacted change', async () => {
        pageProps = {
            recordHistory: {
                limit: 10,
                entries: [
                    {
                        id: 4,
                        createdAt: '2026-10-16T09:00:00+00:00',
                        actorName: 'Ada',
                        action: 'article.updated',
                        subjectType: 'article',
                        subjectId: 1,
                        changedFields: ['name', 'body'],
                        changes: [
                            {
                                field: 'name',
                                old: 'Stara',
                                new: 'Nowa',
                                redacted: false,
                            },
                            {
                                field: 'body',
                                old: null,
                                new: null,
                                redacted: true,
                            },
                        ],
                    },
                ],
            },
        };

        const container = await render();

        expect(container.textContent).toContain('Nazwa: Stara → Nowa');
        expect(container.textContent).toContain('Treść: zmieniono');
        // The values are listed one by one, so the field names are not repeated.
        expect(container.textContent).not.toContain('Zmienione pola');
    });

    it('shows a restore as a sentence instead of a field change', async () => {
        pageProps = {
            recordHistory: {
                limit: 10,
                entries: [
                    {
                        id: 6,
                        createdAt: '2026-10-16T09:00:00+00:00',
                        actorName: 'Ada',
                        action: 'content.revision_restored',
                        subjectType: 'service',
                        subjectId: 1,
                        changedFields: ['revision'],
                        changes: [
                            {
                                field: 'revision',
                                old: null,
                                new: '12',
                                redacted: false,
                            },
                        ],
                    },
                ],
            },
        };

        const container = await render();

        expect(container.textContent).toContain('Przywrócono wersję #12');
        expect(container.textContent).not.toContain('Wersja: — → 12');
    });

    it('shows booleans as yes and no, an empty value as a dash and an unknown field by its name', async () => {
        pageProps = {
            recordHistory: {
                limit: 10,
                entries: [
                    {
                        id: 5,
                        createdAt: '2026-10-16T09:00:00+00:00',
                        actorName: null,
                        action: 'article.updated',
                        subjectType: 'article',
                        subjectId: 1,
                        changedFields: ['published', 'custom_thing'],
                        changes: [
                            {
                                field: 'published',
                                old: 'false',
                                new: 'true',
                                redacted: false,
                            },
                            {
                                field: 'custom_thing',
                                old: null,
                                new: 'Nowa',
                                redacted: false,
                            },
                        ],
                    },
                ],
            },
        };

        const container = await render();

        expect(container.textContent).toContain('Opublikowany: Nie → Tak');
        expect(container.textContent).toContain('custom_thing: — → Nowa');
    });

    it('shows role permissions as given and taken away, not as old and new', async () => {
        const change = {
            field: 'permissions.tags',
            old: 'delete',
            new: 'create, print_labels',
            redacted: false,
        };
        pageProps = {
            recordHistory: {
                limit: 10,
                entries: [
                    {
                        id: 7,
                        createdAt: '2026-10-16T09:00:00+00:00',
                        actorName: 'Ada',
                        action: 'role.updated',
                        subjectType: 'role',
                        subjectId: 1,
                        changedFields: ['permissions.tags'],
                        changes: [change],
                    },
                ],
            },
        };

        const container = await render();

        // An ability without a label is shown readably.
        expect(container.textContent).toContain(
            'Uprawnienia: Tagi (nadano: Dodawanie, Print labels; odebrano: Usuwanie)',
        );
    });
});
