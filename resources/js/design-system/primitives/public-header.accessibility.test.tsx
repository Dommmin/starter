import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { I18nProvider } from '@/i18n';
import type { NavItem } from './nav-item';
import { PublicHeader } from './public-header';

const currentPage = vi.hoisted(() => ({
    url: '/',
    user: null as Record<string, unknown> | null,
    registerUrl: '/register' as string | null,
    search: null as { url: string; suggestionsUrl: string } | null,
    showLoginLink: true,
    stickyHeader: false,
}));

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({
        url: currentPage.url,
        props: {
            auth: {
                user: currentPage.user,
                registerUrl: currentPage.registerUrl,
            },
            i18n: { alternateUrls: {} },
            site: {
                showLoginLink: currentPage.showLoginLink,
                stickyHeader: currentPage.stickyHeader,
            },
            ...(currentPage.search ? { search: currentPage.search } : {}),
        },
    }),
    router: {
        on: () => () => {},
    },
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
    }) => {
        const targetHref = typeof href === 'string' ? href : href.url;
        return (
            <a href={targetHref} data-inertia-link="" {...props}>
                {children}
            </a>
        );
    },
}));

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

const mountedRoots: Root[] = [];

/**
 * Lets a popup module loaded on first opening (see `lazy-popup.ts`) arrive
 * and mount.
 */
async function settleLazyPopup(load: () => Promise<unknown>): Promise<void> {
    await act(async () => {
        await load();
        await new Promise((resolve) => setTimeout(resolve, 0));
    });
}

const initialPage = {
    props: {
        i18n: {
            area: 'public',
            locale: 'en',
            defaultLocale: 'en',
            messages: {},
            fallback: 'en',
            dir: 'ltr',
            availableLocales: [
                { code: 'en', name: 'English', native: 'English', dir: 'ltr' },
                { code: 'pl', name: 'Polish', native: 'Polski', dir: 'ltr' },
            ],
        },
    },
} as unknown as Page<PageProps & SharedPageProps>;

async function render(node: ReactNode): Promise<HTMLElement> {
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

afterEach(async () => {
    currentPage.url = '/';
    currentPage.user = null;
    currentPage.registerUrl = '/register';
    currentPage.search = null;
    currentPage.showLoginLink = true;
    currentPage.stickyHeader = false;
    await act(async () => {
        mountedRoots.splice(0).forEach((root) => root.unmount());
    });
    document.body.replaceChildren();
});

describe('PublicHeader', () => {
    it('stays in the flow unless the sticky header is on, then narrows after scrolling', async () => {
        const plain = await render(<PublicHeader />);
        expect(plain.querySelector('header')?.className).not.toContain(
            'sticky',
        );
        await act(async () => {
            mountedRoots.splice(0).forEach((root) => root.unmount());
        });
        document.body.replaceChildren();

        currentPage.stickyHeader = true;
        const container = await render(<PublicHeader />);
        const header = container.querySelector('header');
        const row = () =>
            container.querySelector<HTMLElement>('header .max-w-6xl');
        expect(header?.className).toContain('sticky');
        expect(row()?.className).toContain('h-16');

        await act(async () => {
            Object.defineProperty(window, 'scrollY', {
                value: 120,
                configurable: true,
            });
            window.dispatchEvent(new Event('scroll'));
        });
        expect(row()?.className).toContain('h-14');
        expect(row()?.className).not.toContain('h-16');

        await act(async () => {
            Object.defineProperty(window, 'scrollY', {
                value: 0,
                configurable: true,
            });
            window.dispatchEvent(new Event('scroll'));
        });
        expect(row()?.className).toContain('h-16');
    });

    it('is a solid bar by default and a transparent one over an opening photo', async () => {
        const solid = await render(<PublicHeader />);
        const solidClass = solid.querySelector('header')?.className ?? '';
        expect(solidClass).toContain('bg-background');
        expect(solidClass).not.toContain('bg-transparent');
        await act(async () => {
            mountedRoots.splice(0).forEach((root) => root.unmount());
        });
        document.body.replaceChildren();

        const overlay = await render(<PublicHeader overlay />);
        const overlayClass = overlay.querySelector('header')?.className ?? '';
        expect(overlayClass).toContain('bg-transparent');
        expect(overlayClass).not.toContain('bg-background');
        // The skip link and the landmark stay.
        expect(overlay.querySelector('a[href="#main-content"]')).not.toBeNull();
    });

    it('offers search only while the search module shares its addresses, and opens the dialog', async () => {
        const without = await render(<PublicHeader />);
        expect(
            without.querySelector('[aria-label="a11y.openSearch"]'),
        ).toBeNull();
        await act(async () => {
            mountedRoots.splice(0).forEach((root) => root.unmount());
        });
        document.body.replaceChildren();

        currentPage.search = {
            url: '/search',
            suggestionsUrl: '/search/suggestions',
        };
        const container = await render(<PublicHeader />);
        const button = container.querySelector<HTMLButtonElement>(
            '[aria-label="a11y.openSearch"]',
        );

        expect(button).not.toBeNull();
        expect(button?.getAttribute('aria-haspopup')).toBe('dialog');
        expect(document.querySelector('[role="combobox"]')).toBeNull();

        await act(async () => {
            button?.click();
        });
        await settleLazyPopup(() => import('./site-search-dialog'));

        expect(document.querySelector('[role="combobox"]')).not.toBeNull();
    });

    it('offers the register action only while sign-up is enabled', async () => {
        const hasRegister = async (registerUrl: string | null) => {
            currentPage.registerUrl = registerUrl;
            const container = await render(<PublicHeader />);
            const found = Array.from(container.querySelectorAll('a')).some(
                (link) => link.getAttribute('href') === '/register',
            );
            await act(async () => {
                mountedRoots.splice(0).forEach((root) => root.unmount());
            });
            document.body.replaceChildren();

            return found;
        };

        expect(await hasRegister('/register')).toBe(true);
        expect(await hasRegister(null)).toBe(false);
    });

    it('hides the sign-in link when the site turns it off', async () => {
        const item: NavItem = {
            id: 'work',
            kind: 'internal',
            label: 'Work',
            href: '/work',
        };
        const hasLogin = () =>
            Array.from(document.querySelectorAll('a')).some(
                (link) => link.getAttribute('href') === '/login',
            );

        await render(<PublicHeader navItems={[item]} />);
        expect(hasLogin()).toBe(true);

        await act(async () => {
            mountedRoots.splice(0).forEach((root) => root.unmount());
        });
        document.body.replaceChildren();

        currentPage.showLoginLink = false;
        currentPage.registerUrl = null;
        const container = await render(<PublicHeader navItems={[item]} />);
        expect(hasLogin()).toBe(false);

        // The menu panel has no sign-in link either.
        await act(async () => {
            container
                .querySelector<HTMLButtonElement>(
                    'button[aria-label="a11y.openMenu"]',
                )
                ?.click();
        });
        await settleLazyPopup(() => import('./mobile-nav-panel'));
        expect(document.querySelector('[role="dialog"]')).not.toBeNull();
        expect(hasLogin()).toBe(false);
    });

    it('keeps the theme and language switchers reachable in the mobile menu without nav items', async () => {
        const container = await render(<PublicHeader />);

        const trigger = container.querySelector<HTMLButtonElement>(
            'button[aria-label="a11y.openMenu"]',
        );
        expect(trigger).not.toBeNull();

        await act(async () => {
            trigger?.click();
        });
        await settleLazyPopup(() => import('./mobile-nav-panel'));

        const dialog = document.querySelector('[role="dialog"]');
        const utilityNames = Array.from(
            dialog?.querySelectorAll('button[aria-haspopup="menu"]') ?? [],
        ).map((button) => ({
            ariaLabel: button.getAttribute('aria-label'),
            text: button.textContent,
        }));
        // Visible captions name the switchers; no icon-only aria-label.
        expect(utilityNames).toEqual([
            { ariaLabel: null, text: 'theme.label: theme.system' },
            { ariaLabel: null, text: 'language.label: English' },
        ]);
        expect(
            document.querySelector('nav[aria-label="nav.menuTitle"]'),
        ).toBeNull();
    });

    it('renders the nav items inline and opens the mobile nav with the same items', async () => {
        const container = await render(
            <PublicHeader
                navItems={[
                    {
                        id: 'features',
                        kind: 'anchor',
                        label: 'Features',
                        href: '#features',
                    },
                ]}
            />,
        );

        expect(container.querySelector('a[href="#features"]')).not.toBeNull();

        const trigger = container.querySelector<HTMLButtonElement>(
            'button[aria-label="a11y.openMenu"]',
        );
        expect(trigger).not.toBeNull();

        await act(async () => {
            trigger?.click();
        });
        await settleLazyPopup(() => import('./mobile-nav-panel'));

        const dialogNav = document.querySelector(
            'nav[aria-label="nav.menuTitle"]',
        );
        expect(dialogNav?.textContent).toContain('Features');

        const closeButton = document.querySelector<HTMLButtonElement>(
            'button[aria-label="a11y.closeMenu"]',
        );
        expect(closeButton).not.toBeNull();

        await act(async () => {
            closeButton?.click();
        });

        expect(
            document.querySelector('nav[aria-label="nav.menuTitle"]'),
        ).toBeNull();

        // Radix returns focus in a timeout scheduled when the dialog unmounts.
        await act(async () => {
            await new Promise((resolve) => setTimeout(resolve, 0));
        });
        expect(document.activeElement).toBe(
            container.querySelector('button[aria-label="a11y.openMenu"]'),
        );
    });

    it('renders each link kind with the element and attributes it requires', async () => {
        const container = await render(
            <PublicHeader
                navItems={[
                    {
                        id: 'articles',
                        kind: 'internal',
                        label: 'Articles',
                        href: '/articles',
                    },
                    {
                        id: 'features',
                        kind: 'anchor',
                        label: 'Features',
                        href: '#features',
                    },
                    {
                        id: 'docs',
                        kind: 'external',
                        label: 'Docs',
                        href: 'https://docs.example.test',
                        newTab: true,
                    },
                ]}
            />,
        );

        const desktop = container;
        const internal = desktop?.querySelector('a[href="/articles"]');
        const anchor = desktop?.querySelector('a[href="#features"]');
        const external = desktop?.querySelector<HTMLAnchorElement>(
            'a[href="https://docs.example.test"]',
        );

        expect(internal?.hasAttribute('data-inertia-link')).toBe(true);
        expect(anchor?.hasAttribute('data-inertia-link')).toBe(false);
        expect(external?.hasAttribute('data-inertia-link')).toBe(false);
        expect(external?.target).toBe('_blank');
        expect(external?.rel).toBe('noopener noreferrer');
        expect(external?.textContent).toContain('a11y.opensInNewTab');
    });

    it('opens a disclosure submenu, closes it with Escape and returns focus', async () => {
        const container = await render(
            <PublicHeader
                navItems={[
                    {
                        id: 'company',
                        kind: 'group',
                        label: 'Company',
                        children: [
                            {
                                id: 'about',
                                kind: 'internal',
                                label: 'About',
                                href: '/about',
                            },
                            {
                                id: 'blog',
                                kind: 'external',
                                label: 'Blog',
                                href: 'https://blog.example.test',
                            },
                        ],
                    },
                ]}
            />,
        );

        const trigger = Array.from(
            container.querySelectorAll<HTMLButtonElement>('button'),
        ).find((button) => button.textContent === 'Company');

        expect(trigger).toBeDefined();
        expect(trigger?.getAttribute('aria-expanded')).toBe('false');
        expect(container.querySelector('[role="menu"]')).toBeNull();
        expect(container.querySelector('a[href="/about"]')).toBeNull();

        await act(async () => {
            trigger?.click();
        });

        expect(trigger?.getAttribute('aria-expanded')).toBe('true');
        const submenu = container.querySelector('ul[aria-label="nav.submenu"]');
        const about =
            submenu?.querySelector<HTMLAnchorElement>('a[href="/about"]');
        expect(about).not.toBeNull();
        expect(
            submenu
                ?.querySelector('a[href="https://blog.example.test"]')
                ?.getAttribute('rel'),
        ).toBe('noopener noreferrer');

        about?.focus();
        await act(async () => {
            about?.dispatchEvent(
                new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }),
            );
        });

        expect(trigger?.getAttribute('aria-expanded')).toBe('false');
        expect(document.activeElement).toBe(trigger);
        expect(container.querySelector('a[href="/about"]')).toBeNull();
    });

    it('closes the submenu when focus leaves it', async () => {
        const container = await render(
            <PublicHeader
                navItems={[
                    {
                        id: 'services',
                        kind: 'internal',
                        label: 'Services',
                        href: '/services',
                        children: [
                            {
                                id: 'design',
                                kind: 'internal',
                                label: 'Design',
                                href: '/services/design',
                            },
                        ],
                    },
                ]}
            />,
        );

        // A parent with its own href is a link next to the toggle.
        const trigger = container.querySelector<HTMLButtonElement>(
            'button[aria-label="nav.submenu"]',
        );

        await act(async () => {
            trigger?.click();
        });

        const links = container.querySelectorAll(
            'ul[aria-label="nav.submenu"] a',
        );
        expect(
            Array.from(links).map((link) => link.getAttribute('href')),
        ).toEqual(['/services/design']);

        await act(async () => {
            trigger?.dispatchEvent(
                new FocusEvent('focusout', {
                    bubbles: true,
                    relatedTarget: document.body,
                }),
            );
        });

        expect(trigger?.getAttribute('aria-expanded')).toBe('false');
    });

    it('marks only the link of the current section as the current page', async () => {
        currentPage.url = '/articles/launch?page=2';
        const container = await render(
            <PublicHeader
                navItems={[
                    {
                        id: 'features',
                        kind: 'anchor',
                        label: 'Features',
                        href: '/#features',
                    },
                    {
                        id: 'articles',
                        kind: 'internal',
                        label: 'Articles',
                        href: 'http://localhost/articles',
                    },
                    {
                        id: 'home',
                        kind: 'internal',
                        label: 'Home',
                        href: '/',
                    },
                ]}
            />,
        );

        const current = container.querySelectorAll('[aria-current="page"]');

        expect(current).toHaveLength(1);
        expect(current[0].textContent).toBe('Articles');
    });

    it('keeps only the main menu inside the navigation landmark', async () => {
        const container = await render(
            <PublicHeader
                navItems={[
                    {
                        id: 'articles',
                        kind: 'internal',
                        label: 'Articles',
                        href: '/articles',
                    },
                ]}
            />,
        );

        const landmarks = container.querySelectorAll('nav');
        const main = container.querySelector(
            'nav[aria-label="a11y.mainNavigation"]',
        );

        expect(landmarks).toHaveLength(1);
        expect(main?.querySelector('a[href="/articles"]')).not.toBeNull();
        expect(main?.querySelectorAll('button')).toHaveLength(0);
        expect(main?.textContent).not.toContain('nav.login');
    });

    it('offers the theme choice in the account menu of a signed-in user', async () => {
        currentPage.user = {
            id: 1,
            name: 'Ada Admin',
            email: 'ada@example.test',
        };
        const container = await render(<PublicHeader />);

        expect(
            container.querySelector('button[aria-label^="a11y.themeSwitcher"]'),
        ).toBeNull();

        const trigger = container.querySelector<HTMLButtonElement>(
            'button[aria-label="a11y.userMenu"]',
        );
        await act(async () => {
            trigger?.dispatchEvent(
                new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }),
            );
        });
        await settleLazyPopup(() => import('./account-menu'));

        const items = Array.from(
            document.querySelectorAll('[role="menuitemradio"]'),
        ).map((item) => item.textContent);

        expect(items).toEqual(['theme.light', 'theme.dark', 'theme.system']);
        // Opened from the keyboard: focus starts on the first item, Escape
        // closes the menu and returns focus to the (now Radix) trigger.
        expect(document.activeElement?.textContent).toBe('theme.light');

        await act(async () => {
            document.activeElement?.dispatchEvent(
                new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }),
            );
        });
        // Radix returns focus in a timeout scheduled when the menu unmounts.
        await act(async () => {
            await new Promise((resolve) => setTimeout(resolve, 0));
        });

        const radixTrigger = container.querySelector<HTMLButtonElement>(
            'button[aria-label="a11y.userMenu"]',
        );
        expect(document.querySelector('[role="menu"]')).toBeNull();
        expect(radixTrigger?.getAttribute('aria-expanded')).toBe('false');
        expect(document.activeElement).toBe(radixTrigger);
    });

    it('keeps a linked parent out of its own submenu', async () => {
        const container = await render(
            <PublicHeader
                navItems={[
                    {
                        id: 'articles',
                        kind: 'internal',
                        label: 'Articles',
                        href: '/articles',
                        children: [
                            {
                                id: 'docs',
                                kind: 'external',
                                label: 'Docs',
                                href: 'https://docs.example.test',
                            },
                        ],
                    },
                ]}
            />,
        );

        const nav = container.querySelector(
            'nav[aria-label="a11y.mainNavigation"]',
        );
        const toggle = nav?.querySelector<HTMLButtonElement>(
            'button[aria-label="nav.submenu"]',
        );

        expect(nav?.querySelector('a[href="/articles"]')?.textContent).toBe(
            'Articles',
        );
        expect(toggle).not.toBeNull();

        await act(async () => {
            toggle?.click();
        });

        const submenu = nav?.querySelector('ul[aria-label="nav.submenu"]');
        expect(
            Array.from(submenu?.querySelectorAll('a') ?? []).map((link) =>
                link.getAttribute('href'),
            ),
        ).toEqual(['https://docs.example.test']);
    });

    it('offers a guest sign-in and sign-up inside the mobile menu panel', async () => {
        const container = await render(
            <PublicHeader
                navItems={[
                    {
                        id: 'articles',
                        kind: 'internal',
                        label: 'Articles',
                        href: '/articles',
                    },
                ]}
            />,
        );

        const trigger = container.querySelector<HTMLButtonElement>(
            'button[aria-label="a11y.openMenu"]',
        );
        await act(async () => {
            trigger?.click();
        });
        await settleLazyPopup(() => import('./mobile-nav-panel'));

        const panel = document.querySelector('[role="dialog"]');
        expect(
            Array.from(panel?.querySelectorAll('a') ?? []).map(
                (link) => link.textContent,
            ),
        ).toEqual(['Articles', 'nav.login', 'nav.register']);
    });
});
