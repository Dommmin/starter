import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import SocialLoginButtons from '@/components/auth/social-login-buttons';
import { I18nProvider } from '@/i18n';
import { Button, type ButtonProps } from './button';
import { ProviderMark } from './provider-mark';

vi.mock('@inertiajs/react', () => ({
    Link: ({ children, href }: { children: ReactNode; href: string }) => (
        <a data-inertia-link="" href={href}>
            {children}
        </a>
    ),
    router: { on: () => () => {} },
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

const roots: Root[] = [];

async function render(node: ReactNode): Promise<HTMLElement> {
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    roots.push(root);
    await act(async () => {
        root.render(
            <I18nProvider initialPage={initialPage}>{node}</I18nProvider>,
        );
    });

    return container;
}

afterEach(async () => {
    await act(async () => roots.splice(0).forEach((root) => root.unmount()));
    document.body.replaceChildren();
});

describe('ProviderMark', () => {
    it('is decorative for both providers', async () => {
        const view = await render(
            <>
                <ProviderMark provider="google" />
                <ProviderMark provider="github" />
            </>,
        );

        expect(view.querySelector('img')?.getAttribute('alt')).toBe('');
        expect(view.querySelectorAll('[aria-hidden="true"]')).toHaveLength(2);
    });
});

describe('Button fullPage', () => {
    it('renders a plain anchor that Inertia does not intercept', async () => {
        const view = await render(
            <Button href="/auth/github" fullPage>
                Go
            </Button>,
        );
        const anchor = view.querySelector('a');

        expect(anchor?.getAttribute('href')).toBe('/auth/github');
        expect(anchor?.hasAttribute('data-inertia-link')).toBe(false);
    });

    it('is rejected without href or together with external', () => {
        // @ts-expect-error fullPage needs an href
        const withoutHref: ButtonProps = { children: 'Go', fullPage: true };
        // @ts-expect-error fullPage excludes external
        const withExternal: ButtonProps = {
            children: 'Go',
            href: '/x',
            external: true,
            fullPage: true,
        };

        expect([withoutHref, withExternal]).toHaveLength(2);
    });
});

describe('SocialLoginButtons', () => {
    it('renders nothing without providers', async () => {
        const view = await render(<SocialLoginButtons providers={[]} />);

        expect(view.querySelector('a')).toBeNull();
    });

    it('names each button by its visible text and links to the provider route', async () => {
        const view = await render(
            <SocialLoginButtons
                providers={[
                    { provider: 'google', url: '/auth/google' },
                    { provider: 'github', url: '/auth/github' },
                ]}
            />,
        );
        const links = [...view.querySelectorAll('a')];

        expect(links.map((link) => link.getAttribute('href'))).toEqual([
            '/auth/google',
            '/auth/github',
        ]);
        expect(
            links.every((link) => !link.hasAttribute('data-inertia-link')),
        ).toBe(true);
        expect(
            links.every((link) => (link.textContent ?? '').trim() !== ''),
        ).toBe(true);
    });
});
