import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { ContentRevisions } from '@/components/admin/content-revisions';
import { I18nProvider } from '@/i18n';

const post = vi.fn();

let pageProps: Record<string, unknown> = {};

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: pageProps }),
    router: {
        on: () => () => {},
        post: (...args: unknown[]) => post(...args),
    },
    Link: ({ children }: { children: unknown }) => <a>{children as string}</a>,
}));

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

const initialPage = {
    props: {
        i18n: {
            area: 'admin',
            locale: 'en',
            defaultLocale: 'en',
            messages: {
                admin: {
                    audit: { system: 'System' },
                    trash: { cancel: 'Cancel' },
                    revisions: {
                        title: 'Earlier versions',
                        empty: 'No earlier versions yet.',
                        entry: 'Content before the change by :author',
                        restore: 'Restore',
                        confirmTitle: 'Restore this version?',
                        confirmDescription:
                            'Unsaved changes in the form are lost.',
                        confirm: 'Restore version',
                        limit: 'The :limit newest versions are kept.',
                        diff: {
                            show: 'Show changes',
                            hide: 'Hide changes',
                            loading: 'Loading changes…',
                            failed: 'The changes could not be loaded.',
                            none: 'No differences.',
                            legend: 'Removed lines were in this version.',
                            added: 'Added',
                            removed: 'Removed',
                            formatting: 'Only the formatting changed.',
                            fields: { name: 'Name' },
                        },
                    },
                },
            },
            fallback: 'en',
            dir: 'ltr',
            availableLocales: [],
        },
    },
} as unknown as Page<PageProps & SharedPageProps>;

const revision = {
    id: 7,
    createdAt: '2026-10-16T09:00:00+00:00',
    authorName: 'Ada',
    titles: ['EN: Old name'],
    showUrl: '/admin/records/service/1/revisions/7',
    restoreUrl: '/admin/records/service/1/revisions/7/restore',
};

const diff = {
    fields: [
        {
            locale: null,
            field: 'name',
            lines: [
                { type: 'removed', text: 'Old name' },
                { type: 'added', text: 'New name' },
            ],
        },
    ],
};

const mountedRoots: Root[] = [];

async function render(): Promise<HTMLElement> {
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    mountedRoots.push(root);

    await act(async () => {
        root.render(
            <I18nProvider initialPage={initialPage}>
                <ContentRevisions />
            </I18nProvider>,
        );
    });

    return container;
}

function buttonWith(label: string): HTMLButtonElement {
    const button = [...document.body.querySelectorAll('button')].find(
        (candidate) => candidate.textContent === label,
    );

    if (!button) {
        throw new Error(`No button labelled "${label}"`);
    }

    return button;
}

async function click(label: string): Promise<void> {
    await act(async () => {
        buttonWith(label).click();
    });
}

afterEach(() => {
    for (const root of mountedRoots.splice(0)) {
        act(() => root.unmount());
    }
    document.body.innerHTML = '';
    pageProps = {};
    post.mockClear();
    vi.unstubAllGlobals();
});

describe('ContentRevisions', () => {
    it('renders nothing without shared revisions', async () => {
        const container = await render();

        expect(container.textContent).toBe('');
    });

    it('loads the changes of a version from its show address', async () => {
        const fetchMock = vi.fn().mockResolvedValue({
            ok: true,
            json: async () => diff,
        });
        vi.stubGlobal('fetch', fetchMock);
        pageProps = { revisions: [revision] };

        const container = await render();
        await click('Show changes');

        expect(fetchMock).toHaveBeenCalledWith(
            revision.showUrl,
            expect.objectContaining({ credentials: 'same-origin' }),
        );
        expect(container.textContent).toContain('Old name');
        expect(container.textContent).toContain('New name');
    });

    it('sends the restore to the restore address of the chosen version', async () => {
        pageProps = { revisions: [revision] };

        await render();
        await click('Restore');
        await click('Restore version');

        expect(post).toHaveBeenCalledWith(
            revision.restoreUrl,
            {},
            expect.objectContaining({ preserveState: false }),
        );
    });
});
