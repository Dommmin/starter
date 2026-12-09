import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { I18nProvider } from '@/i18n';
import PublicSearch from './search';

const get = vi.fn();

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({
        url: '/search',
        props: { search: { url: '/search', suggestionsUrl: '/search/s' } },
    }),
    Head: ({ children }: { children?: ReactNode }) => <>{children}</>,
    router: { on: () => () => {}, get: (...args: unknown[]) => get(...args) },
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

vi.mock('@/design-system/primitives', async (importOriginal) => {
    const original =
        await importOriginal<typeof import('@/design-system/primitives')>();

    return {
        ...original,
        Seo: () => null,
        PublicChrome: ({ children }: { children: ReactNode }) => (
            <>{children}</>
        ),
    };
});

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

const initialPage = {
    props: {
        i18n: {
            area: 'public',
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

async function render(
    props: Partial<App.Data.Search.PublicSearchPageData>,
): Promise<HTMLElement> {
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    mountedRoots.push(root);

    await act(async () => {
        root.render(
            <I18nProvider initialPage={initialPage}>
                <PublicSearch
                    query=""
                    results={[]}
                    tooShort={false}
                    locale="en"
                    {...props}
                />
            </I18nProvider>,
        );
    });

    return container;
}

afterEach(async () => {
    get.mockReset();
    await act(async () => {
        mountedRoots.splice(0).forEach((root) => root.unmount());
    });
    document.body.replaceChildren();
});

describe('PublicSearch', () => {
    it('has a labelled search form that posts to the results address', async () => {
        const page = await render({});
        const form = page.querySelector('form[role="search"]');

        expect(form?.getAttribute('action')).toBe('/search');
        expect(form?.getAttribute('method')).toBe('get');
        expect(page.querySelector('input[name="q"]')).not.toBeNull();
        expect(page.textContent).toContain('search.prompt');
    });

    it('lists the results under a heading per type', async () => {
        const page = await render({
            query: 'bread',
            results: [
                {
                    type: 'article',
                    title: 'Bread news',
                    url: '/articles/bread',
                    excerpt: 'Fresh',
                },
                {
                    type: 'page',
                    title: 'Bakery',
                    url: '/bakery',
                    excerpt: null,
                },
            ],
        });

        const headings = Array.from(page.querySelectorAll('h3')).map(
            (heading) => heading.textContent,
        );
        expect(headings).toEqual([
            'search.groups.page',
            'search.groups.article',
        ]);
        expect(
            page.querySelector<HTMLAnchorElement>('a[href="/bakery"]')
                ?.textContent,
        ).toBe('Bakery');
        expect(page.textContent).toContain('Fresh');
    });

    it('says when nothing was found and when the phrase is too short', async () => {
        const none = await render({ query: 'zzz' });
        expect(none.textContent).toContain('search.empty');
        expect(none.querySelectorAll('h3')).toHaveLength(0);
        await act(async () => {
            mountedRoots.splice(0).forEach((root) => root.unmount());
        });
        document.body.replaceChildren();

        const short = await render({ query: 'z', tooShort: true });
        expect(short.textContent).toContain('search.tooShort');
    });

    it('submits through Inertia with the trimmed phrase', async () => {
        const page = await render({ query: 'bread' });
        const input = page.querySelector<HTMLInputElement>('input[name="q"]')!;

        await act(async () => {
            Object.getOwnPropertyDescriptor(
                window.HTMLInputElement.prototype,
                'value',
            )!.set!.call(input, '  tea  ');
            input.dispatchEvent(new Event('input', { bubbles: true }));
        });
        await act(async () => {
            page.querySelector('form')!.dispatchEvent(
                new Event('submit', { bubbles: true, cancelable: true }),
            );
        });

        expect(get).toHaveBeenCalledWith(
            '/search',
            { q: 'tea' },
            expect.anything(),
        );
    });
});
