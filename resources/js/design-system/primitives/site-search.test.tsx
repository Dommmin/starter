import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { act } from 'react';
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
import { SiteSearchDialog } from './site-search-dialog';

const visit = vi.fn();

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: {} }),
    router: { on: () => () => {}, visit: (url: string) => visit(url) },
}));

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

const results: App.Data.Search.PublicSearchResultData[] = [
    {
        type: 'page',
        title: 'Bakery offer',
        url: '/bakery-offer',
        excerpt: 'Fresh bread every morning',
    },
    {
        type: 'article',
        title: 'Bread news',
        url: '/articles/bread',
        excerpt: null,
    },
];

const mountedRoots: Root[] = [];
const fetchMock = vi.fn();

async function render(): Promise<void> {
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    mountedRoots.push(root);

    await act(async () => {
        root.render(
            <I18nProvider initialPage={initialPage}>
                <SiteSearchDialog
                    open
                    onOpenChange={() => {}}
                    searchUrl="/search"
                    suggestionsUrl="/search/suggestions"
                />
            </I18nProvider>,
        );
    });
}

function input(): HTMLInputElement {
    return document.querySelector<HTMLInputElement>('[role="combobox"]')!;
}

async function type(value: string): Promise<void> {
    await act(async () => {
        Object.getOwnPropertyDescriptor(
            window.HTMLInputElement.prototype,
            'value',
        )!.set!.call(input(), value);
        input().dispatchEvent(new Event('input', { bubbles: true }));
    });
}

async function pause(): Promise<void> {
    await act(async () => {
        await vi.advanceTimersByTimeAsync(250);
    });
}

async function press(key: string): Promise<void> {
    await act(async () => {
        input().dispatchEvent(
            new KeyboardEvent('keydown', { key, bubbles: true }),
        );
    });
}

function optionTexts(): string[] {
    return Array.from(document.querySelectorAll('[role="option"]')).map(
        (option) => option.textContent ?? '',
    );
}

function answer(body: unknown, ok = true) {
    fetchMock.mockResolvedValue({ ok, json: () => Promise.resolve(body) });
}

beforeEach(() => {
    vi.useFakeTimers();
    visit.mockReset();
    fetchMock.mockReset();
    vi.stubGlobal('fetch', fetchMock);
});

afterEach(() => {
    for (const root of mountedRoots.splice(0)) {
        act(() => root.unmount());
    }
    document.body.innerHTML = '';
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

describe('SiteSearchDialog', () => {
    it('asks for suggestions only after a pause and from two characters', async () => {
        answer({ query: 'br', results });
        await render();

        await type('b');
        await pause();
        expect(fetchMock).not.toHaveBeenCalled();

        await type('br');
        await pause();

        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(fetchMock.mock.calls[0][0]).toBe('/search/suggestions?q=br');
    });

    it('lists suggestions grouped by type and ends with the full results link', async () => {
        answer({ query: 'bread', results });
        await render();

        await type('bread');
        await pause();

        const texts = optionTexts();
        expect(texts).toHaveLength(3);
        expect(texts[0]).toContain('Bakery offer');
        expect(texts[0]).toContain('Fresh bread every morning');
        expect(texts[1]).toContain('Bread news');
        expect(texts[2]).toContain('search.showAll');
        expect(document.body.textContent).toContain('search.groups.page');
        expect(document.body.textContent).toContain('search.groups.article');
    });

    it('encodes the phrase in the request and in the results address', async () => {
        answer({ query: 'a&b c', results: [] });
        await render();

        await type('a&b c');
        await pause();
        await press('Enter');

        expect(fetchMock.mock.calls[0][0]).toBe(
            '/search/suggestions?q=a%26b%20c',
        );
        expect(visit).toHaveBeenCalledWith('/search?q=a%26b%20c');
    });

    it('moves with the arrow keys and opens the highlighted suggestion with Enter', async () => {
        answer({ query: 'bread', results });
        await render();
        await type('bread');
        await pause();

        await press('ArrowDown');
        expect(
            document
                .querySelectorAll('[role="option"]')[1]
                .getAttribute('aria-selected'),
        ).toBe('true');
        expect(input().getAttribute('aria-activedescendant')).toBe(
            document.querySelectorAll('[role="option"]')[1].id,
        );

        await press('Enter');

        expect(visit).toHaveBeenCalledWith('/articles/bread');
    });

    it('goes to the results page on Enter before any suggestion arrived', async () => {
        fetchMock.mockReturnValue(new Promise(() => {}));
        await render();
        await type('bread');
        await pause();

        await press('Enter');

        expect(visit).toHaveBeenCalledWith('/search?q=bread');
    });

    it('announces a failed request and still offers the results page', async () => {
        answer({}, false);
        await render();

        await type('bread');
        await pause();

        expect(document.querySelector('[role="status"]')?.textContent).toBe(
            'search.error',
        );
        expect(optionTexts()).toEqual(['search.showAll']);
    });

    it('announces when nothing was found', async () => {
        answer({ query: 'zzz', results: [] });
        await render();

        await type('zzz');
        await pause();

        expect(document.querySelector('[role="status"]')?.textContent).toBe(
            'search.empty',
        );
    });

    it('aborts the previous request when the phrase changes', async () => {
        const signals: AbortSignal[] = [];
        fetchMock.mockImplementation((_url: string, init: RequestInit) => {
            signals.push(init.signal as AbortSignal);

            return new Promise(() => {});
        });
        await render();

        await type('br');
        await pause();
        await type('bre');
        await pause();

        expect(signals).toHaveLength(2);
        expect(signals[0].aborted).toBe(true);
        expect(signals[1].aborted).toBe(false);
    });
});
