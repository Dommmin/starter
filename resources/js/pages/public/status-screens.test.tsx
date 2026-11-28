import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { I18nProvider } from '@/i18n';
import ComingSoon from './coming-soon';
import Maintenance from './maintenance';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children, href }: { children: ReactNode; href: string }) => (
        <a href={href}>{children}</a>
    ),
    router: { on: () => () => {} },
    usePage: () => ({ props: { seo: { noindex: true } }, url: '/' }),
}));

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

const initialPage = {
    props: {
        i18n: {
            area: 'public',
            locale: 'en',
            defaultLocale: 'en',
            fallback: 'en',
            dir: 'ltr',
            availableLocales: [],
            messages: {
                accessibility: { open: 'Accessibility settings' },
            },
        },
    },
} as unknown as Page<PageProps & SharedPageProps>;

const mountedRoots: Root[] = [];

async function render(screen: ReactNode): Promise<HTMLElement> {
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    mountedRoots.push(root);

    await act(async () => {
        root.render(
            <I18nProvider initialPage={initialPage}>{screen}</I18nProvider>,
        );
    });

    return container;
}

afterEach(async () => {
    for (const root of mountedRoots.splice(0)) {
        await act(async () => root.unmount());
    }

    document.body.innerHTML = '';
});

describe('guest status screens', () => {
    it.each([
        [
            'maintenance',
            <Maintenance key="m" contactEmail={null} minutesLeft={null} />,
        ],
        ['coming soon', <ComingSoon key="c" contactEmail={null} />],
    ])('%s offers the accessibility preferences', async (_name, screen) => {
        const container = await render(screen);

        expect(
            container.querySelector(
                'button[aria-label="Accessibility settings"]',
            ),
        ).not.toBeNull();
    });
});
