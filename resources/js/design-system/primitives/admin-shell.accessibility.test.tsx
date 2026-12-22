import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { FileText, LayoutGrid, Settings } from 'lucide-react';
import { act, type ReactNode } from 'react';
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
import { AdminShell, type AdminShellProps } from './admin-shell';

const visit = vi.fn();

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: {} }),
    router: {
        on: () => () => {},
        visit: (...args: unknown[]) => visit(...args),
        flushAll: () => {},
        patch: () => {},
    },
    Link: ({
        href,
        children,
        prefetch: _prefetch,
        as: _as,
        ...props
    }: {
        href: string | { url: string };
        children: ReactNode;
        prefetch?: boolean;
        as?: string;
        [key: string]: unknown;
    }) => {
        const targetHref = typeof href === 'string' ? href : href.url;
        return (
            <a href={targetHref} {...props}>
                {children}
            </a>
        );
    },
}));

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

const mountedRoots: Root[] = [];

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

const shellProps: Omit<AdminShellProps, 'children'> = {
    brandName: 'Starter',
    brandSubtitle: 'Administration',
    homeHref: '/admin',
    siteHref: '/',
    navGroups: [
        {
            id: 'dashboard',
            items: [
                {
                    id: 'dashboard',
                    label: 'Dashboard',
                    href: '/admin',
                    icon: LayoutGrid,
                    isCurrent: false,
                },
            ],
        },
        {
            id: 'content',
            label: 'Content',
            items: [
                {
                    id: 'pages',
                    label: 'Pages',
                    href: '/admin/pages',
                    icon: FileText,
                    isCurrent: true,
                },
            ],
        },
    ],
    footerItems: [
        {
            id: 'settings',
            label: 'Platform settings',
            href: '/settings/profile',
            icon: Settings,
            isCurrent: false,
        },
    ],
    breadcrumbs: [{ label: 'Dashboard', href: '/admin' }, { label: 'Pages' }],
    user: { name: 'Anna Kowalczyk', email: 'anna@example.test' },
    profileHref: '/settings/profile',
    logoutHref: '/logout',
};

const treeProps: Partial<AdminShellProps> = {
    navGroups: [
        {
            id: 'communication',
            label: 'Communication',
            defaultOpen: true,
            items: [
                {
                    id: 'newsletter',
                    label: 'Newsletter',
                    href: '/admin/newsletter',
                    icon: FileText,
                    isCurrent: false,
                    children: [
                        {
                            id: 'newsletter-settings',
                            label: 'Newsletter settings',
                            href: '/admin/newsletter/settings',
                            isCurrent: false,
                        },
                        {
                            id: 'contact',
                            label: 'Hidden section',
                            href: '/admin/newsletter#section-contact',
                            isCurrent: false,
                            searchOnly: true,
                        },
                    ],
                },
            ],
        },
    ],
    footerItems: [],
    breadcrumbs: [],
};

/** The same tree with the sub-entry as the current page. */
const currentChildProps: Partial<AdminShellProps> = {
    ...treeProps,
    navGroups: treeProps.navGroups!.map((group) => ({
        ...group,
        defaultOpen: false,
        items: group.items.map((item) => ({
            ...item,
            children: item.children?.map((child) => ({
                ...child,
                isCurrent: child.id === 'newsletter-settings',
            })),
        })),
    })),
};

function sidebar(container: HTMLElement): HTMLElement {
    return container.querySelector('aside') as HTMLElement;
}

function toggle(container: HTMLElement): HTMLButtonElement {
    return sidebar(container).querySelector(
        'button[aria-label="admin.shell.submenu: Newsletter"]',
    ) as HTMLButtonElement;
}

async function click(element: HTMLElement): Promise<void> {
    await act(async () => element.click());
}

async function render(
    overrides: Partial<AdminShellProps> = {},
): Promise<HTMLElement> {
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    mountedRoots.push(root);

    await draw(root, overrides);

    return container;
}

async function draw(
    root: Root,
    overrides: Partial<AdminShellProps>,
): Promise<void> {
    await act(async () => {
        root.render(
            <I18nProvider initialPage={initialPage}>
                <AdminShell {...shellProps} {...overrides}>
                    <h1>Pages</h1>
                </AdminShell>
            </I18nProvider>,
        );
    });
}

/** New props for the shell rendered last, as after a visit. */
async function rerender(overrides: Partial<AdminShellProps>): Promise<void> {
    await draw(mountedRoots[mountedRoots.length - 1], overrides);
}

async function pressKey(
    target: EventTarget,
    key: string,
    init: KeyboardEventInit = {},
): Promise<void> {
    await act(async () => {
        target.dispatchEvent(
            new KeyboardEvent('keydown', { key, bubbles: true, ...init }),
        );
    });
}

async function type(input: HTMLInputElement, value: string): Promise<void> {
    await act(async () => {
        Object.getOwnPropertyDescriptor(
            HTMLInputElement.prototype,
            'value',
        )!.set!.call(input, value);
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
}

function palette(): HTMLElement | null {
    return document.body.querySelector('[role="dialog"]');
}

function accessibleName(dialog: HTMLElement | null): string | null {
    const labelId = dialog?.getAttribute('aria-labelledby');

    return labelId
        ? (document.getElementById(labelId)?.textContent ?? null)
        : null;
}

beforeEach(() => {
    visit.mockReset();
});

afterEach(async () => {
    window.localStorage.clear();
    await act(async () => {
        mountedRoots.splice(0).forEach((root) => root.unmount());
    });
    document.body.replaceChildren();
});

describe('AdminShell', () => {
    it('exposes landmarks, a skip link and marks the current section', async () => {
        const container = await render();

        expect(
            container.querySelector('a[href="#admin-main"]')?.textContent,
        ).toBe('a11y.skipToContent');
        expect(container.querySelector('main#admin-main')).not.toBeNull();
        expect(
            container.querySelector(
                'aside[aria-label="admin.shell.sidebarLabel"] nav[aria-label="admin.shell.modulesLabel"]',
            ),
        ).not.toBeNull();

        const current = container.querySelectorAll('[aria-current="page"]');
        const currentLink = container.querySelector(
            'a[aria-current="page"][href="/admin/pages"]',
        );
        expect(currentLink?.textContent).toBe('Pages');
        // Only the nav link and the last breadcrumb are current.
        expect(current).toHaveLength(2);

        const group = container.querySelector('[role="group"]');
        const labelId = group?.getAttribute('aria-labelledby');
        expect(labelId && document.getElementById(labelId)?.textContent).toBe(
            'Content',
        );
    });

    it('renders breadcrumbs with the last crumb as the current page', async () => {
        const container = await render();
        const crumbs = container.querySelector(
            'nav[aria-label="admin.shell.breadcrumbLabel"] ol',
        );

        expect(crumbs?.querySelector('a[href="/admin"]')?.textContent).toBe(
            'Dashboard',
        );
        expect(
            crumbs?.querySelector('[aria-current="page"]')?.textContent,
        ).toBe('Pages');
    });

    it('opens the command palette with Ctrl+K and closes it with Escape', async () => {
        await render();
        expect(palette()).toBeNull();

        await pressKey(document, 'k', { ctrlKey: true });

        const dialog = palette();
        expect(accessibleName(dialog)).toBe('admin.command.title');
        const input = dialog?.querySelector<HTMLInputElement>(
            'input[role="combobox"]',
        );
        expect(document.activeElement).toBe(input);

        await pressKey(input as HTMLInputElement, 'Escape');
        expect(palette()).toBeNull();
    });

    it('filters commands, moves the active option and visits it on Enter', async () => {
        await render();
        await pressKey(document, 'k', { metaKey: true });

        const input = palette()?.querySelector<HTMLInputElement>(
            'input[role="combobox"]',
        ) as HTMLInputElement;
        const options = () =>
            Array.from(
                palette()?.querySelectorAll('[role="option"]') ?? [],
            ).map((option) => option.textContent);

        expect(options()).toEqual(['Dashboard', 'Pages', 'Platform settings']);

        await pressKey(input, 'ArrowDown');
        const active = palette()?.querySelector('[aria-selected="true"]');
        expect(active?.textContent).toBe('Pages');
        expect(input.getAttribute('aria-activedescendant')).toBe(active?.id);

        await type(input, 'sett');
        expect(options()).toEqual(['Platform settings']);

        await pressKey(input, 'Enter');
        expect(visit).toHaveBeenCalledWith('/settings/profile');
        expect(palette()).toBeNull();
    });

    it('shows an empty state instead of an empty listbox', async () => {
        await render();
        await pressKey(document, 'k', { ctrlKey: true });

        const input = palette()?.querySelector<HTMLInputElement>(
            'input[role="combobox"]',
        ) as HTMLInputElement;
        await type(input, 'zzz');

        expect(palette()?.querySelectorAll('[role="option"]')).toHaveLength(0);
        expect(input.hasAttribute('aria-activedescendant')).toBe(false);
        expect(palette()?.textContent).toContain('admin.command.empty');

        await pressKey(input, 'Enter');
        expect(visit).not.toHaveBeenCalled();
    });

    it('opens the mobile navigation drawer as a labelled modal', async () => {
        const container = await render();
        const trigger = container.querySelector<HTMLButtonElement>(
            'button[aria-label="a11y.openMenu"]',
        );

        await act(async () => {
            trigger?.click();
        });

        const drawer = palette();
        expect(trigger?.getAttribute('aria-expanded')).toBe('true');
        expect(accessibleName(drawer)).toBe('admin.shell.sidebarLabel');
        // Radix makes the drawer modal by hiding the rest of the page.
        expect(container.getAttribute('aria-hidden')).toBe('true');
        expect(
            drawer?.querySelector('button[aria-label="a11y.closeMenu"]'),
        ).not.toBeNull();
        expect(drawer?.querySelector('a[href="/admin/pages"]')).not.toBeNull();
    });

    it('lists drawn sub-entries with their parent before a query', async () => {
        await render(treeProps);
        await pressKey(document, 'k', { ctrlKey: true });

        const options = Array.from(
            palette()?.querySelectorAll('[role="option"]') ?? [],
        ).map((option) => option.textContent);
        expect(options).toEqual([
            'Newsletter',
            'Newsletter settingsNewsletter',
        ]);
    });

    it('draws children below their parent when the parent is expanded', async () => {
        const container = await render(treeProps);
        const child = () =>
            sidebar(container).querySelector(
                'a[href="/admin/newsletter/settings"]',
            );

        expect(child()).toBeNull();

        await click(toggle(container));

        const list = document.getElementById(
            toggle(container).getAttribute('aria-controls') as string,
        );
        expect(list?.contains(child())).toBe(true);
        expect(child()?.textContent).toBe('Newsletter settings');
        expect(
            sidebar(container)
                .querySelector('a[href="/admin/newsletter"]')
                ?.compareDocumentPosition(child() as Node),
        ).toBe(Node.DOCUMENT_POSITION_FOLLOWING);
    });

    it('expands the parent of the current page and marks only the child as current', async () => {
        window.localStorage.setItem(
            'admin-nav-groups',
            JSON.stringify({ 'item:newsletter': false }),
        );
        const container = await render(currentChildProps);

        expect(toggle(container).getAttribute('aria-expanded')).toBe('true');
        const current = sidebar(container).querySelectorAll(
            '[aria-current="page"]',
        );
        expect(current).toHaveLength(1);
        expect(current[0].getAttribute('href')).toBe(
            '/admin/newsletter/settings',
        );
    });

    it('toggles children with a separate button', async () => {
        const container = await render(treeProps);
        const parent = sidebar(container).querySelector(
            'a[href="/admin/newsletter"]',
        ) as HTMLAnchorElement;
        const button = toggle(container);

        // The parent stays a plain link: it navigates and toggles nothing.
        expect(parent.contains(button)).toBe(false);
        expect(parent.hasAttribute('aria-expanded')).toBe(false);
        expect(button.getAttribute('aria-expanded')).toBe('false');
        expect(
            document.getElementById(
                button.getAttribute('aria-controls') as string,
            ),
        ).not.toBeNull();

        await click(button);
        expect(button.getAttribute('aria-expanded')).toBe('true');
        expect(
            JSON.parse(
                window.localStorage.getItem('admin-nav-groups') as string,
            ),
        ).toEqual({ 'item:newsletter': true });

        await click(button);
        expect(button.getAttribute('aria-expanded')).toBe('false');
    });

    it('does not draw searchOnly children', async () => {
        const container = await render(treeProps);
        await click(toggle(container));

        expect(sidebar(container).textContent).not.toContain('Hidden section');
    });

    it('gives the sidebar and the drawer their own submenu ids', async () => {
        const container = await render(currentChildProps);
        await click(
            container.querySelector(
                'button[aria-label="a11y.openMenu"]',
            ) as HTMLButtonElement,
        );

        const ids = Array.from(document.querySelectorAll('[id]')).map(
            (element) => element.id,
        );
        expect(new Set(ids).size).toBe(ids.length);
        expect(
            palette()?.querySelector('a[href="/admin/newsletter/settings"]'),
        ).not.toBeNull();
    });

    describe('scrolling to the current entry', () => {
        /** A 100px tall nav whose current link lies at `top`. */
        function layOut(top: number): void {
            vi.spyOn(
                HTMLElement.prototype,
                'getBoundingClientRect',
            ).mockImplementation(function (this: HTMLElement) {
                const isCurrent = this.getAttribute('aria-current') === 'page';

                return (
                    isCurrent
                        ? { top, bottom: top + 40 }
                        : { top: 0, bottom: 100 }
                ) as DOMRect;
            });
        }

        const nav = (root: ParentNode) =>
            root.querySelector('nav') as HTMLElement;

        afterEach(() => vi.restoreAllMocks());

        it('brings a current link below the fold into the nav on mount', async () => {
            layOut(150);
            const focused = document.activeElement;
            const container = await render(currentChildProps);

            expect(nav(sidebar(container)).scrollTop).toBe(90);
            expect(document.documentElement.scrollTop).toBe(0);
            expect(document.activeElement).toBe(focused);
        });

        it('leaves a visible current link where it is', async () => {
            layOut(30);
            const container = await render(currentChildProps);

            expect(nav(sidebar(container)).scrollTop).toBe(0);
        });

        it('does the same in the drawer', async () => {
            layOut(150);
            const container = await render(currentChildProps);

            await click(
                container.querySelector(
                    'button[aria-label="a11y.openMenu"]',
                ) as HTMLButtonElement,
            );

            expect(nav(palette() as HTMLElement).scrollTop).toBe(90);
        });

        it('follows the current entry into a folded group', async () => {
            layOut(150);
            window.localStorage.setItem(
                'admin-nav-groups',
                JSON.stringify({ communication: false }),
            );
            const container = await render(treeProps);
            expect(nav(sidebar(container)).scrollTop).toBe(0);

            await rerender(currentChildProps);

            expect(nav(sidebar(container)).scrollTop).toBe(90);
        });

        it('does not scroll again while the current entry stays', async () => {
            layOut(150);
            const container = await render(currentChildProps);
            nav(sidebar(container)).scrollTop = 0;

            await click(toggle(container));
            await click(toggle(container));

            expect(nav(sidebar(container)).scrollTop).toBe(0);
        });
    });
});
