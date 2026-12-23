import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { I18nProvider } from '@/i18n';
import { BrandLogo } from './brand-logo';
import { bottomBarOverlap } from './bottom-bar';
import { Button, type ButtonProps } from './button';
import { HeaderUtility } from './header-utility';
import { PublicChrome } from './public-chrome';

const sharedProps = vi.hoisted(() => ({
    current: {} as Record<string, unknown>,
}));

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({
        props: {
            auth: { user: null },
            i18n: { alternateUrls: {} },
            ...sharedProps.current,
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

// The form itself has its own tests; here only its place in the frame counts.
vi.mock('./newsletter-signup', () => ({
    NewsletterSignup: () =>
        sharedProps.current.newsletter ? (
            <section data-testid="newsletter-signup" />
        ) : null,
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
                brand: {
                    name: 'Acme',
                    firstPart: 'Punkt',
                    secondPart: 'Startowy',
                },
            },
            fallback: 'en',
            dir: 'ltr',
            availableLocales: [],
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

function makeSite(
    overrides: Partial<App.Data.Settings.SiteSettingsData> = {},
): App.Data.Settings.SiteSettingsData {
    return {
        name: 'Panel Name',
        isCustomized: true,
        logo: null,
        tagline: null,
        footerText: 'Panel footer line',
        contact: {
            email: 'office@panel.test',
            phone: '+48 123 456 789',
            address: null,
            taxId: null,
            mapUrl: null,
            mapLatitude: null,
            mapLongitude: null,
            openingHours: null,
        },
        social: [
            {
                network: 'github',
                label: 'GitHub',
                url: 'https://github.com/panel',
            },
        ],
        announcement: null,
        showLoginLink: true,
        stickyHeader: false,
        ...overrides,
    };
}

afterEach(async () => {
    sharedProps.current = {};
    await act(async () => {
        mountedRoots.splice(0).forEach((root) => root.unmount());
    });
    document.body.replaceChildren();
});

describe('PublicChrome', () => {
    it('keeps the compact footer links accessible and skips empty columns', async () => {
        sharedProps.current.direction = 'professional';
        const container = await render(
            <PublicChrome
                footer={{
                    groups: [
                        {
                            id: 'empty',
                            kind: 'group',
                            label: 'Empty',
                            children: [],
                        },
                        {
                            id: 'policy',
                            legal: true,
                            kind: 'internal',
                            label: 'Privacy',
                            href: '/privacy',
                        },
                    ],
                }}
            >
                <p>Body</p>
            </PublicChrome>,
        );
        const footer = container.querySelector('footer');
        expect(footer?.dataset.layout).toBe('compact');
        expect(footer?.querySelector('[data-slot="footer-links"]')).toBeNull();
        expect(footer?.querySelectorAll('a[href="/privacy"]')).toHaveLength(1);
        expect(footer?.textContent).not.toContain('Empty');
        expect(footer?.querySelector('a[href="/privacy"]')?.textContent).toBe(
            'Privacy',
        );
    });

    it.each(['clinic', 'editorial'])(
        'presents %s hours separately without repeating the wordmark',
        async (direction) => {
            sharedProps.current.direction = direction;
            const container = await render(
                <PublicChrome
                    footer={{
                        contact: {
                            email: 'desk@example.test',
                            openingHours: [
                                { days: 'Mon', hours: '08:00–15:00' },
                            ],
                        },
                    }}
                >
                    <p>Body</p>
                </PublicChrome>,
            );
            const footer = container.querySelector('footer');
            expect(footer?.dataset.layout).toBe('contact');
            expect(footer?.querySelectorAll('dl')).toHaveLength(1);
            expect(footer?.querySelector('dd')?.textContent).toBe(
                '08:00–15:00',
            );
            expect(
                footer?.querySelector('[data-slot="footer-wordmark"]'),
            ).toBeNull();
            expect(
                footer?.querySelector('a[href="mailto:desk@example.test"]'),
            ).not.toBeNull();
        },
    );

    it('frames the page with the header, the skip-link target and the footer', async () => {
        const container = await render(
            <PublicChrome
                navItems={[
                    {
                        id: 'features',
                        kind: 'anchor',
                        label: 'Features',
                        href: '#features',
                    },
                ]}
                footer={{
                    contact: { email: 'hello@example.test' },
                }}
            >
                <p>Page body</p>
            </PublicChrome>,
        );

        const header = container.querySelector('header');
        const main = container.querySelector('main#main-content');
        const footer = container.querySelector('footer');

        expect(header?.querySelector('a[href="#main-content"]')).not.toBeNull();
        expect(header?.querySelector('a[href="#features"]')).not.toBeNull();
        expect(main?.textContent).toBe('Page body');
        expect(
            footer?.querySelector('a[href="mailto:hello@example.test"]'),
        ).not.toBeNull();
        expect(footer?.textContent).toContain(
            `© ${new Date().getFullYear()} Acme`,
        );
        // Header, main and footer are siblings, in document order.
        expect(header?.nextElementSibling).toBe(main);
        expect(main?.nextElementSibling).toBe(footer);
    });

    it('leaves out the newsletter sign-up only when the page asks', async () => {
        sharedProps.current = { newsletter: true };

        const shown = await render(
            <PublicChrome>
                <p>Page body</p>
            </PublicChrome>,
        );
        const hidden = await render(
            <PublicChrome newsletterSignup={false}>
                <p>Page body</p>
            </PublicChrome>,
        );

        expect(
            shown.querySelector('[data-testid="newsletter-signup"]'),
        ).not.toBeNull();
        expect(
            hidden.querySelector('[data-testid="newsletter-signup"]'),
        ).toBeNull();
    });

    it('renders the shared navigation menus unless the page passes its own', async () => {
        sharedProps.current = {
            navigation: {
                header: [
                    {
                        id: 1,
                        label: 'Shared blog',
                        href: '/articles',
                        kind: 'internal',
                        newTab: false,
                        children: [],
                    },
                ],
                footer: [
                    {
                        id: 2,
                        label: 'Legal',
                        kind: 'group',
                        newTab: false,
                        children: [
                            {
                                id: 3,
                                label: 'Privacy',
                                href: '/privacy-policy',
                                kind: 'internal',
                                newTab: false,
                                children: [],
                            },
                        ],
                    },
                ],
            },
        };

        const shared = await render(
            <PublicChrome>
                <p>Body</p>
            </PublicChrome>,
        );

        expect(
            shared.querySelector('header a[href="/articles"]')?.textContent,
        ).toContain('Shared blog');
        expect(shared.querySelector('footer')?.textContent).toContain('Legal');
        expect(
            shared.querySelector('footer a[href="/privacy-policy"]'),
        ).not.toBeNull();

        const own = await render(
            <PublicChrome
                navItems={[
                    { id: 'own', kind: 'anchor', label: 'Own', href: '#own' },
                ]}
                footer={{ groups: [] }}
            >
                <p>Body</p>
            </PublicChrome>,
        );

        expect(own.querySelector('header a[href="#own"]')).not.toBeNull();
        expect(own.querySelector('header a[href="/articles"]')).toBeNull();
        expect(
            own.querySelector('footer a[href="/privacy-policy"]'),
        ).toBeNull();
    });

    it('offers the theme switcher in the footer to guests only', async () => {
        // Icon switcher: named by aria-label; inline one: by its caption.
        const themeButton = (root: Element | null | undefined) =>
            Array.from(root?.querySelectorAll('button') ?? []).find(
                (button) =>
                    button
                        .getAttribute('aria-label')
                        ?.startsWith('a11y.themeSwitcher') ||
                    button.textContent?.startsWith('theme.label'),
            ) ?? null;

        const guest = await render(
            <PublicChrome>
                <p>Page body</p>
            </PublicChrome>,
        );

        expect(themeButton(guest.querySelector('footer'))).not.toBeNull();
        expect(themeButton(guest.querySelector('header'))).toBeNull();

        sharedProps.current = {
            auth: {
                user: { id: 1, name: 'Ada Admin', email: 'ada@example.test' },
            },
        };
        const signedIn = await render(
            <PublicChrome>
                <p>Page body</p>
            </PublicChrome>,
        );

        expect(themeButton(signedIn.querySelector('footer'))).toBeNull();
        expect(themeButton(signedIn.querySelector('header'))).toBeNull();
    });

    it('uses the copyright line the page passes', async () => {
        const container = await render(
            <PublicChrome footer={{ copyright: '© 2026 Custom' }}>
                <p>Body</p>
            </PublicChrome>,
        );

        expect(container.querySelector('footer')?.textContent).toContain(
            '© 2026 Custom',
        );
    });
});

describe('PublicChrome site settings defaults', () => {
    it('fills the brand, copyright, contact and social links from the shared site prop', async () => {
        sharedProps.current.site = makeSite();
        const container = await render(
            <PublicChrome>
                <p>Body</p>
            </PublicChrome>,
        );

        const header = container.querySelector('header');
        const footer = container.querySelector('footer');

        expect(header?.textContent).toContain('Panel Name');
        expect(footer?.textContent).toContain(
            `© ${new Date().getFullYear()} Panel footer line`,
        );
        expect(
            footer?.querySelector('a[href="mailto:office@panel.test"]'),
        ).not.toBeNull();
        expect(
            footer?.querySelector('a[href="https://github.com/panel"]'),
        ).not.toBeNull();
    });

    it('shows the tax id, the map link and grouped opening hours of the site', async () => {
        const office = { opens: '09:00', closes: '17:00' };
        sharedProps.current.site = makeSite({
            contact: {
                email: null,
                phone: null,
                address: null,
                taxId: 'PL 123-456-32-18',
                mapUrl: 'https://maps.example.test/acme',
                mapLatitude: 52.229676,
                mapLongitude: 21.012229,
                openingHours: [
                    { day: 'monday', ...office },
                    { day: 'tuesday', ...office },
                    { day: 'wednesday', ...office },
                    { day: 'thursday', ...office },
                    { day: 'friday', ...office },
                    { day: 'saturday', opens: null, closes: null },
                    { day: 'sunday', opens: null, closes: null },
                ],
            },
        });
        const container = await render(
            <PublicChrome>
                <p>Body</p>
            </PublicChrome>,
        );

        const footer = container.querySelector('footer');
        const mapLink = footer?.querySelector(
            'a[href="https://maps.example.test/acme"]',
        );

        // The test catalog is empty, so the label renders as its key.
        expect(footer?.textContent).toContain('footer.taxId');
        expect(mapLink?.getAttribute('target')).toBe('_blank');
        // The map stays a button until the visitor loads it.
        expect(footer?.querySelector('iframe')).toBeNull();
        expect(footer?.textContent).toContain('map.load');
        expect(
            [...(footer?.querySelectorAll('dt') ?? [])].map(
                (term) => term.textContent,
            ),
        ).toHaveLength(2);
        expect(footer?.querySelector('dl')?.textContent).toContain(
            '09:00–17:00',
        );
    });

    it('lets the page override the defaults and keeps the catalog brand before the first save', async () => {
        sharedProps.current.site = makeSite({
            isCustomized: false,
            footerText: null,
        });
        const container = await render(
            <PublicChrome
                footer={{
                    copyright: '© 2026 Page line',
                    contact: { email: 'page@example.test' },
                    social: [],
                }}
            >
                <p>Body</p>
            </PublicChrome>,
        );

        const header = container.querySelector('header');
        const footer = container.querySelector('footer');

        expect(header?.textContent).not.toContain('Panel Name');
        expect(footer?.textContent).toContain('© 2026 Page line');
        expect(
            footer?.querySelector('a[href="mailto:page@example.test"]'),
        ).not.toBeNull();
        expect(
            footer?.querySelector('a[href="mailto:office@panel.test"]'),
        ).toBeNull();
        expect(
            footer?.querySelector('a[href="https://github.com/panel"]'),
        ).toBeNull();
    });

    it('uses the site logo with the site name as its accessible name', async () => {
        sharedProps.current.site = makeSite({
            logo: {
                sources: [],
                src: '/storage/logo-640.png',
                srcset: '/storage/logo-640.png 640w',
                width: 640,
                height: 360,
            },
        });
        const container = await render(
            <PublicChrome>
                <p>Body</p>
            </PublicChrome>,
        );

        const logo = container.querySelector<HTMLImageElement>(
            'header img[src="/storage/logo-640.png"]',
        );
        expect(logo?.alt).toBe('Panel Name');
    });
});

describe('BrandLogo', () => {
    it('renders the site announcement as a named region above the header', async () => {
        sharedProps.current = {
            site: makeSite({
                announcement: {
                    message: 'Closed 24–26.12',
                    tone: 'warning',
                    display: 'bar',
                    linkUrl: '/contact',
                    linkLabel: 'Opening hours',
                },
            }),
        };

        const container = await render(
            <PublicChrome>
                <p>Body</p>
            </PublicChrome>,
        );

        const region = container.querySelector('section[aria-label]');
        expect(region?.getAttribute('aria-label')).toBe('announcement.label');
        expect(region?.textContent).toContain('Closed 24–26.12');
        expect(region?.querySelector('a[href="/contact"]')?.textContent).toBe(
            'Opening hours',
        );
        expect(region?.querySelector('a')?.getAttribute('target')).toBeNull();
        expect(
            region!.compareDocumentPosition(
                container.querySelector('header')!,
            ) & Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('opens an absolute announcement link in a new tab and renders no bar without an announcement', async () => {
        sharedProps.current = {
            site: makeSite({
                announcement: {
                    message: 'New price list',
                    tone: 'info',
                    display: 'bar',
                    linkUrl: 'https://example.com/prices',
                    linkLabel: 'Prices',
                },
            }),
        };

        const withLink = await render(
            <PublicChrome>
                <p>Body</p>
            </PublicChrome>,
        );

        expect(
            withLink
                .querySelector('section[aria-label] a')
                ?.getAttribute('rel'),
        ).toBe('noopener noreferrer');

        sharedProps.current = { site: makeSite() };
        const without = await render(
            <PublicChrome>
                <p>Body</p>
            </PublicChrome>,
        );

        expect(without.querySelector('section[aria-label]')).toBeNull();
    });

    it('shows the saved site brand in a header without brand props (auth pages)', async () => {
        sharedProps.current = { site: makeSite() };
        const container = await render(<HeaderUtility />);

        expect(
            container.querySelector('header a[aria-label="Panel Name"]')
                ?.textContent,
        ).toBe('Panel Name');
    });

    it('renders the saved name in one tone', async () => {
        const container = await render(<BrandLogo name="Panel Name" />);

        const link = container.querySelector('a');
        expect(link?.getAttribute('aria-label')).toBe('Panel Name');
        expect(link?.textContent).toBe('Panel Name');
        expect(link?.querySelectorAll('span span')).toHaveLength(0);
    });

    it('keeps the full name of a truncated long brand available', async () => {
        const longName = 'Studio Test Kowalski & Partnerzy Sp. z o.o.';
        const container = await render(<BrandLogo name={longName} />);

        const link = container.querySelector('a');
        expect(link?.getAttribute('aria-label')).toBe(longName);
        expect(
            link?.querySelector(`span[title="${longName}"]`)?.textContent,
        ).toBe(longName);
    });

    it('renders the two-tone catalog brand without a name', async () => {
        const container = await render(<BrandLogo />);

        const link = container.querySelector('a');
        expect(link?.getAttribute('aria-label')).toBe('Acme');
        expect(link?.textContent).toBe('Punkt Startowy');
        expect(link?.querySelectorAll('span span')).toHaveLength(1);
    });
});

describe('PublicChrome theme preview', () => {
    async function notice(
        theme: Record<string, unknown>,
    ): Promise<HTMLElement | undefined> {
        sharedProps.current = {
            theme: { slug: 'ocean', effect: null, ...theme },
        };
        await render(<PublicChrome>Page</PublicChrome>);

        return [
            ...document.querySelectorAll<HTMLElement>('[role="status"]'),
        ].find((status) => status.textContent?.includes('themePreview.'));
    }

    afterEach(() => {
        Reflect.deleteProperty(HTMLElement.prototype, 'showPopover');
    });

    it('leads from a draft back to its form', async () => {
        const status = await notice({
            preview: true,
            editUrl: '/admin/themes/7/edit',
        });

        expect(status?.querySelector('a')?.getAttribute('href')).toBe(
            '/admin/themes/7/edit',
        );
        expect(status?.querySelector('a')?.textContent).toBe(
            'themePreview.edit',
        );
        expect(status?.querySelector('button')?.textContent).toBe(
            'themePreview.end',
        );
    });

    it('only ends the preview of a finished theme', async () => {
        const status = await notice({ preview: true, editUrl: null });

        expect(status?.querySelector('button')).not.toBeNull();
        expect(status?.querySelector('a')).toBeNull();
    });

    it('stays out of the page, which custom css may hide or cover', async () => {
        const showPopover = vi.fn();
        Object.assign(HTMLElement.prototype, { showPopover });

        const status = await notice({ preview: true, editUrl: null });

        // Only <html> and <body> hold it, and the guard in the document keeps
        // those and this slot visible.
        expect(status?.parentElement).toBe(document.body);
        expect(status?.dataset.slot).toBe('theme-preview-notice');
        // The top layer is above any z-index.
        expect(status?.getAttribute('popover')).toBe('manual');
        expect(showPopover.mock.contexts).toEqual([status]);
    });

    it('lifts the floating buttons and rises above the cookie banner itself', async () => {
        const banner = document.createElement('section');
        banner.setAttribute('data-bottom-bar', '');
        banner.getBoundingClientRect = () =>
            new DOMRect(0, window.innerHeight - 120, 300, 120);
        document.body.append(banner);

        const status = await notice({ preview: true, editUrl: null });

        expect(status?.hasAttribute('data-bottom-bar')).toBe(true);
        expect(status?.style.bottom).toContain('120px');
        banner.remove();
    });

    it.each([
        // getBoundingClientRect() of an element with display: none.
        ['hides', new DOMRect(0, 0, 0, 0)],
        ['folds up', new DOMRect(0, 40, 300, 0)],
    ])('stays at the bottom when css %s the banner', async (_, rect) => {
        const banner = document.createElement('section');
        banner.setAttribute('data-bottom-bar', '');
        banner.getBoundingClientRect = () => rect;
        document.body.append(banner);

        const status = await notice({ preview: true, editUrl: null });

        expect(status?.style.bottom).toBe('');
        expect(bottomBarOverlap()).toBe(0);
        banner.remove();
    });

    it('stays inside the window when css moves the banner to the top', async () => {
        const banner = document.createElement('section');
        banner.setAttribute('data-bottom-bar', '');
        banner.getBoundingClientRect = () => new DOMRect(0, 0, 300, 120);
        document.body.append(banner);

        const status = await notice({ preview: true, editUrl: null });

        // The lift ends where the notice would leave the window.
        expect(status?.style.bottom).toMatch(
            /^calc\(min\(.+, 100dvh - var\(--theme-preview-clearance.*\)$/,
        );
        banner.remove();
    });

    it('has the floating buttons measure again after it moved', async () => {
        const status = await notice({ preview: true, editUrl: null });
        const banner = document.createElement('section');
        banner.setAttribute('data-bottom-bar', '');
        banner.getBoundingClientRect = () =>
            new DOMRect(0, window.innerHeight - 120, 300, 120);
        document.body.append(banner);
        const seen: (string | undefined)[] = [];
        const measure = () => seen.push(status?.style.bottom);
        window.addEventListener('resize', measure);

        await act(async () => {
            window.dispatchEvent(new Event('resize'));
            await new Promise((done) => requestAnimationFrame(done));
        });
        await act(async () => {});

        window.removeEventListener('resize', measure);
        banner.remove();
        expect(seen[0]).toBe('');
        expect(seen.at(-1)).toContain('120px');
    });

    it('stays away without a preview', async () => {
        expect(await notice({ preview: false, editUrl: null })).toBeUndefined();
    });
});

describe('Button download', () => {
    it('renders a plain download anchor instead of an Inertia link', async () => {
        const container = await render(
            <>
                <Button href="/exports/users.csv" download="users.csv">
                    Export
                </Button>
                <Button href="/media/1/original" download variant="outline">
                    Original
                </Button>
            </>,
        );

        const named = container.querySelector<HTMLAnchorElement>(
            'a[href="/exports/users.csv"]',
        );
        const plain = container.querySelector<HTMLAnchorElement>(
            'a[href="/media/1/original"]',
        );

        expect(named?.getAttribute('download')).toBe('users.csv');
        expect(named?.hasAttribute('data-inertia-link')).toBe(false);
        expect(plain?.getAttribute('download')).toBe('');
        expect(plain?.hasAttribute('data-inertia-link')).toBe(false);
    });

    it('keeps using an Inertia link without download', async () => {
        const container = await render(<Button href="/users">Users</Button>);

        const link = container.querySelector('a[href="/users"]');
        expect(link?.hasAttribute('data-inertia-link')).toBe(true);
        expect(link?.hasAttribute('download')).toBe(false);
    });

    it('keeps a closed styling API', () => {
        const props: ButtonProps = {
            children: 'Export',
            download: true,
            // @ts-expect-error ADR-019: screens cannot restyle primitives.
            className: 'mt-4',
        };

        expect(props.download).toBe(true);
    });
});
