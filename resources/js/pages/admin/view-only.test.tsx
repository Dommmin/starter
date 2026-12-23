import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { PushSettingsPanel } from '@/components/admin/push-settings-panel';
import { SiteLaunchPanel } from '@/components/admin/site-launch-panel';
import { SmsSettingsPanel } from '@/components/admin/sms-settings-panel';
import { TurnstileSettingsPanel } from '@/components/admin/turnstile-settings-panel';
import { I18nProvider } from '@/i18n';
import AdminArticlesIndex from './articles/index';
import AdminFaqsIndex from './faqs/index';
import AdminHomeSectionsIndex from './home-sections/index';
import AdminNavigationIndex from './navigation/index';
import AdminPagesIndex from './pages/index';
import AdminPageSectionsIndex from './pages/sections/index';
import AdminContentQualityIndex from './quality/index';
import AdminNotFoundLogsIndex from './redirects/not-found';
import AdminSystem from './system';

let pageProps: Record<string, unknown> = {};

vi.mock('@inertiajs/react', () => ({
    router: { on: () => () => {}, visit: vi.fn() },
    usePage: () => ({ props: pageProps }),
    usePoll: () => ({ start: vi.fn(), stop: vi.fn() }),
    useForm: <T extends Record<string, unknown>>(initial: T) => ({
        data: initial,
        errors: {},
        processing: false,
        recentlySuccessful: false,
        setData: vi.fn(),
        setDefaults: vi.fn(),
        reset: vi.fn(),
        submit: vi.fn(),
    }),
    Head: () => null,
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

    // The settings panels are folded cards.
    await act(async () => {
        container
            .querySelectorAll<HTMLButtonElement>(
                'button[aria-expanded="false"]:not([aria-haspopup])',
            )
            .forEach((button) => button.click());
    });

    return container;
}

function buttonLabels(container: HTMLElement): (string | null)[] {
    return Array.from(
        container.querySelectorAll('button:not([aria-expanded])'),
    ).map((button) => button.textContent);
}

/** Fields a person could still change. */
function editable(container: HTMLElement): Element[] {
    return Array.from(
        container.querySelectorAll<HTMLInputElement>(
            'input, textarea, [role="switch"], [role="combobox"]',
        ),
    ).filter((control) => !control.disabled && !control.readOnly);
}

afterEach(async () => {
    await act(async () => roots.splice(0).forEach((root) => root.unmount()));
    document.body.replaceChildren();
    pageProps = {};
});

const launch = (canUpdate: boolean): App.Data.Admin.System.SiteLaunchData => ({
    comingSoon: false,
    noindex: false,
    maintenance: true,
    maintenanceUntil: null,
    checklist: [{ key: 'test_mail', done: false }],
    testMailRecipient: 'owner@example.test',
    canUpdate,
});
const push = (canUpdate: boolean) => ({
    enabled: true,
    contactEmail: 'owner@example.test',
    devices: 2,
    canUpdate,
});
const turnstile = (canUpdate: boolean) => ({
    siteKey: 'synthetic-site-key',
    hasSecret: true,
    enabled: true,
    canUpdate,
});
const sms = (canUpdate: boolean) => ({
    senderName: 'Bakery',
    hasToken: true,
    live: true,
    canUpdate,
});

describe('settings panels of the system page', () => {
    const panels = {
        launch: (canUpdate: boolean) => (
            <SiteLaunchPanel launch={launch(canUpdate)} />
        ),
        push: (canUpdate: boolean) => (
            <PushSettingsPanel push={push(canUpdate)} />
        ),
        turnstile: (canUpdate: boolean) => (
            <TurnstileSettingsPanel turnstile={turnstile(canUpdate)} />
        ),
        sms: (canUpdate: boolean) => <SmsSettingsPanel sms={sms(canUpdate)} />,
    };

    it.each(Object.entries(panels))(
        '%s shows the state without a field or button to an account that only views',
        async (_name, panel) => {
            const viewer = await render(panel(false));

            expect(editable(viewer)).toEqual([]);
            expect(viewer.querySelector('input[type="password"]')).toBeNull();
            expect(buttonLabels(viewer).filter(Boolean)).toEqual([]);

            const editor = await render(panel(true));

            expect(editable(editor).length).toBeGreaterThan(0);
            expect(buttonLabels(editor).filter(Boolean).length).toBeGreaterThan(
                0,
            );
        },
    );
});

describe('system page', () => {
    const props = (
        canUpdate: boolean,
        canViewPages: boolean,
        canExportContent: boolean,
    ) => ({
        launch: launch(canUpdate),
        push: push(canUpdate),
        turnstile: turnstile(canUpdate),
        sms: sms(canUpdate),
        canViewPages,
        canExportContent,
        system: {
            appName: 'Starter',
            environment: 'testing',
            debugMode: false,
            phpVersion: '8.5',
            laravelVersion: '13',
            databaseDriver: 'sqlite',
            cacheDriver: 'array',
            queueDriver: 'sync',
        },
        security: {
            requireTwoFactorForAdmin: true,
            sessionLifetime: 120,
            httpsEnabled: true,
        },
        modules: [{ key: 'content', status: 'active' }],
        adminSettings: { defaultAdminLocale: 'en' },
    });

    it('links the export and the pages only for an account that may open them', async () => {
        pageProps = props(true, false, false);
        const viewer = await render(<AdminSystem />);
        expect(viewer.querySelectorAll('a')).toHaveLength(0);

        pageProps = props(true, true, true);
        const editor = await render(<AdminSystem />);
        expect(
            Array.from(editor.querySelectorAll('a')).map((link) =>
                link.getAttribute('href'),
            ),
        ).toEqual(['/admin/system/export', '/admin/pages']);
    });
});

describe('home sections', () => {
    it('leads an account that only views to the read-only section', async () => {
        pageProps = {
            items: [
                {
                    id: 7,
                    type: 'hero',
                    anchor: 'hero',
                    enabled: true,
                    position: 1,
                    title: 'Welcome',
                    updatedAt: null,
                },
            ],
            locale: 'en',
            locales: { available: [], default: 'en' },
            can: { view: true, update: false, reorder: false },
        };
        const container = await render(<AdminHomeSectionsIndex />);
        const link = container.querySelector('a');

        expect(link?.getAttribute('href')).toBe('/admin/home-sections/7/edit');
        expect(link?.getAttribute('aria-label')).toBe(
            'admin.homeSections.viewLabel',
        );
        expect(container.querySelector('[role="switch"]')).toBeNull();
    });
});

/** Labels of the row menu opened by the first trigger with the given name. */
async function rowMenu(container: HTMLElement, name: string, index = 0) {
    await act(async () => {
        container
            .querySelectorAll<HTMLButtonElement>(`button[aria-label="${name}"]`)
            [index].dispatchEvent(
                new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }),
            );
    });

    return Array.from(document.querySelectorAll('[role="menuitem"]')).map(
        (item) => item.textContent,
    );
}

describe('sections of a page', () => {
    const sections = (
        props: Partial<App.Data.Admin.Pages.PageSectionsIndexData>,
    ) => ({
        pageId: 1,
        pageTitle: 'Page',
        locale: 'en',
        locales: { available: [], default: 'en' },
        items: [
            { id: 7, type: 'hero', title: 'One', enabled: true },
            { id: 8, type: 'cta', title: 'Two', enabled: true },
        ],
        availableTypes: ['hero'],
        canUpdate: true,
        blocks: [{ id: 3, name: 'Block', type: 'cta', uses: 0 }],
        sharedSectionIds: [],
        publishLocked: false,
        lockedSectionIds: [],
        ...props,
    });
    const menu = 'admin.pages.sections.rowActionsLabel';

    it('offers nothing but reading on a published page without the right to publish, and says why', async () => {
        pageProps = sections({ canUpdate: false, publishLocked: true });
        const container = await render(<AdminPageSectionsIndex />);

        expect(container.textContent).toContain(
            'admin.pages.sections.publishLocked',
        );
        expect(buttonLabels(container).filter(Boolean)).toEqual([]);
        expect(await rowMenu(container, menu)).toEqual([
            'admin.pages.sections.actionView',
        ]);
    });

    it('keeps every action and no explanation with the right', async () => {
        pageProps = sections({});
        const container = await render(<AdminPageSectionsIndex />);

        expect(container.textContent).not.toContain('publishLocked');
        expect(buttonLabels(container)).toContain('admin.pages.sections.add');
        expect(await rowMenu(container, menu)).toEqual([
            'admin.pages.sections.actionEdit',
            'admin.pages.sections.actionHide',
            'admin.pages.sections.moveDown',
            'admin.pages.blocks.share',
            'admin.pages.sections.delete',
        ]);
    });

    it('only views a block that is live on another page, and still detaches it', async () => {
        pageProps = sections({ sharedSectionIds: [7], lockedSectionIds: [7] });
        const container = await render(<AdminPageSectionsIndex />);
        const labels = await rowMenu(container, menu);

        expect(labels).toContain('admin.pages.sections.actionView');
        expect(labels).toContain('admin.pages.blocks.detach');
        expect(labels).not.toContain('admin.pages.sections.actionEdit');
    });
});

describe('published record without the right to publish', () => {
    it.each([
        ['admin.pages', () => <AdminPagesIndex />],
        ['admin.articles', () => <AdminArticlesIndex />],
    ])(
        '%s says "view" for it and "edit" for a draft',
        async (prefix, screen) => {
            const item = { title: 'Record', locale: 'en', locales: ['en'] };
            for (const [hasPublished, publish, label] of [
                [true, false, 'actionView'],
                [false, false, 'actionEdit'],
                [true, true, 'actionEdit'],
            ] as const) {
                pageProps = {
                    items: [{ ...item, id: 1, status: 'draft', hasPublished }],
                    pagination: {
                        page: 1,
                        totalPages: 1,
                        total: 1,
                        perPage: 15,
                    },
                    filters: {
                        search: '',
                        sort: 'updated_at',
                        direction: 'desc',
                    },
                    locales: { available: [], default: 'en' },
                    can: { update: true, publish },
                };
                const container = await render(screen());

                expect(
                    await rowMenu(container, `${prefix}.rowActionsLabel`),
                ).toEqual([`${prefix}.${label}`]);
                await act(async () =>
                    roots.splice(0).forEach((root) => root.unmount()),
                );
                document.body.replaceChildren();
            }
        },
    );
});

describe('row action that opens the record', () => {
    const record = {
        id: 7,
        title: 'Record',
        question: 'Record',
        slug: 'record',
        status: 'published',
        published: true,
        locale: 'en',
        locales: ['en'],
        updatedAt: null,
    };
    const list = {
        items: [record],
        pagination: { page: 1, totalPages: 1, total: 1, perPage: 15 },
        filters: { search: '', sort: 'updated_at', direction: 'desc' },
        locales: { available: [], default: 'en' },
    };
    const abilities = (update: boolean) => ({
        can: { create: false, update, delete: false, duplicate: false },
    });

    it.each([
        [
            'pages',
            'admin.pages',
            () => <AdminPagesIndex />,
            (update: boolean) => ({ ...list, ...abilities(update) }),
        ],
        [
            'articles',
            'admin.articles',
            () => <AdminArticlesIndex />,
            (update: boolean) => ({ ...list, ...abilities(update) }),
        ],
        [
            'questions',
            'admin.faqs',
            () => <AdminFaqsIndex />,
            (update: boolean) => ({ ...list, ...abilities(update) }),
        ],
        [
            'page sections',
            'admin.pages.sections',
            () => <AdminPageSectionsIndex />,
            (canUpdate: boolean) => ({
                pageId: 1,
                pageTitle: 'Page',
                locale: 'en',
                locales: { available: [], default: 'en' },
                items: [{ ...record, type: 'hero', enabled: true }],
                availableTypes: [],
                canUpdate,
                blocks: [],
                sharedSectionIds: [],
                lockedSectionIds: [],
            }),
        ],
    ])(
        'says "view" for %s without the right to change them',
        async (_name, prefix, screen, props) => {
            async function firstAction(update: boolean) {
                pageProps = props(update);
                const container = await render(screen());
                const trigger = container.querySelector<HTMLButtonElement>(
                    `button[aria-label="${prefix}.rowActionsLabel"]`,
                )!;
                await act(async () => {
                    trigger.dispatchEvent(
                        new KeyboardEvent('keydown', {
                            key: 'Enter',
                            bubbles: true,
                        }),
                    );
                });
                const label =
                    document.querySelector('[role="menuitem"]')?.textContent;
                await act(async () =>
                    roots.splice(0).forEach((root) => root.unmount()),
                );
                document.body.replaceChildren();

                return label;
            }

            expect(await firstAction(false)).toBe(`${prefix}.actionView`);
            expect(await firstAction(true)).toBe(`${prefix}.actionEdit`);
        },
    );

    it('says "view" for menu items without the right to change them', async () => {
        for (const [update, label] of [
            [false, 'admin.navigation.actionView'],
            [true, 'admin.navigation.actionEdit'],
        ] as const) {
            pageProps = {
                location: 'header',
                locale: 'en',
                locales: { available: [], default: 'en' },
                items: [{ id: 7, type: 'page', label: 'About', children: [] }],
                can: { create: false, update, delete: false, reorder: false },
            };
            const container = await render(<AdminNavigationIndex />);
            const link = Array.from(container.querySelectorAll('a')).find(
                (node) => node.getAttribute('href')?.includes('/7/edit'),
            );

            expect(link?.textContent).toBe(label);
            expect(link?.getAttribute('aria-label')).toBe(`${label}Label`);
        }
    });
});

describe('404 monitor', () => {
    const items = [
        { id: 1, path: '/old', hits: 3, lastReferer: null, lastSeenAt: null },
    ];

    async function actions(canCreateRedirect: boolean, canDismiss: boolean) {
        pageProps = { items, canCreateRedirect, canDismiss };
        const container = await render(<AdminNotFoundLogsIndex />);
        const trigger = container.querySelector<HTMLButtonElement>(
            'button[aria-label="admin.redirects.rowActionsLabel"]',
        );
        await act(async () => {
            trigger?.dispatchEvent(
                new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }),
            );
        });

        return Array.from(document.querySelectorAll('[role="menuitem"]')).map(
            (item) => item.textContent,
        );
    }

    it('offers no removal without the right to delete redirects', async () => {
        expect(await actions(true, false)).toEqual([
            'admin.redirects.notFound.createRedirect',
        ]);
    });

    it('offers the removal with the right to delete redirects', async () => {
        expect(await actions(false, true)).toEqual([
            'admin.redirects.notFound.dismiss',
        ]);
    });
});

describe('content quality', () => {
    it('names a record the account may not open without a link', async () => {
        const issue = {
            type: 'missing_description',
            locale: 'en',
            detail: null,
        };
        pageProps = {
            issues: [
                { ...issue, id: 'a', label: 'Closed', editUrl: null },
                {
                    ...issue,
                    id: 'b',
                    label: 'Open',
                    editUrl: '/admin/pages/1/edit',
                },
            ],
            total: 2,
            audit: null,
            canRunAudit: false,
        };
        const container = await render(<AdminContentQualityIndex />);

        expect(container.textContent).toContain('Closed');
        expect(
            Array.from(container.querySelectorAll('td a')).map(
                (link) => link.textContent,
            ),
        ).toEqual(['Open']);
    });
});
