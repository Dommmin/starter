import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { I18nProvider } from '@/i18n';
import { NextSteps } from './next-steps';

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: { auth: { user: null } } }),
    router: { on: () => () => {} },
    Link: ({
        href,
        children,
    }: {
        href: string | { url: string };
        children: React.ReactNode;
    }) => <a href={typeof href === 'string' ? href : href.url}>{children}</a>,
}));

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

const mountedRoots: Root[] = [];

const initialPage = {
    props: {
        i18n: {
            area: 'public',
            locale: 'en',
            defaultLocale: 'en',
            messages: {
                projects: { servicesHeading: 'Services in this project' },
                nextSteps: { contact: 'Talk to us about your project' },
            },
            fallback: 'en',
            dir: 'ltr',
            availableLocales: [],
        },
    },
} as unknown as Page<PageProps & SharedPageProps>;

async function render(node: React.ReactNode): Promise<HTMLElement> {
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

afterEach(() => {
    for (const root of mountedRoots.splice(0)) {
        act(() => root.unmount());
    }
    document.body.replaceChildren();
});

describe('NextSteps', () => {
    it('links the services and the contact section', async () => {
        const container = await render(
            <NextSteps
                services={[{ title: 'Interiors', url: '/services/interiors' }]}
                contactUrl="/#contact"
            />,
        );

        expect(container.querySelector('h2')?.textContent).toBe(
            'Services in this project',
        );
        const hrefs = [...container.querySelectorAll('a')].map((a) =>
            a.getAttribute('href'),
        );
        expect(hrefs).toEqual(['/services/interiors', '/#contact']);
        expect(container.querySelector('ol li h3 a')?.textContent).toBe(
            'Interiors',
        );
    });

    it('shows only the contact link without services and nothing without either', async () => {
        const contactOnly = await render(<NextSteps contactUrl="/#contact" />);
        expect(contactOnly.querySelector('h2')).toBeNull();
        expect(contactOnly.querySelectorAll('a')).toHaveLength(1);

        const empty = await render(<NextSteps />);
        expect(empty.innerHTML).toBe('');
    });
});
