import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { I18nProvider } from '@/i18n';
import AdminContactFormsIndex from './index';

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
                <AdminContactFormsIndex />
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

const items = [
    {
        id: 5,
        key: 'quote',
        title: 'Quote form',
        fieldsCount: 2,
        enabled: true,
    },
];

describe('AdminContactFormsIndex', () => {
    it('links the title to the editor only when the form can be changed', async () => {
        props = { items, canCreate: false, canUpdate: true };
        expect(links(await render())).toContain('Quote form');

        props = { items, canCreate: false, canUpdate: false };
        const readOnly = await render();

        expect(readOnly.textContent).toContain('Quote form');
        expect(links(readOnly)).not.toContain('Quote form');
    });
});
