import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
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
import AdminThemesIndex from './index';

type IndexProps = App.Data.Admin.Themes.ThemeIndexData;
type Row = App.Data.Admin.Themes.ThemeRowData;

const deleteMock = vi.fn();
const visitMock = vi.fn();
let pageProps: IndexProps & { errors: Record<string, string> };

vi.mock('@inertiajs/react', () => ({
    useHttp: (data: Record<string, string>) => ({
        data,
        errors: {},
        processing: false,
        setData: () => {},
        reset: () => {},
        clearErrors: () => {},
        post: async () => undefined,
    }),
    usePage: () => ({ props: pageProps }),
    router: {
        delete: (...args: unknown[]) => deleteMock(...args),
        visit: (...args: unknown[]) => visitMock(...args),
        on: () => () => {},
    },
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
            messages: {
                admin: {
                    themes: {
                        index: {
                            editNamed: 'Edit theme: :name',
                            viewNamed: 'View theme: :name',
                            copyNamed: 'Copy theme: :name',
                            actions: 'More actions: :name',
                            deleteTitle: 'Delete the theme “:name”?',
                        },
                    },
                },
            },
            fallback: 'en',
            dir: 'ltr',
            availableLocales: [],
        },
    },
} as unknown as Page<PageProps & SharedPageProps>;

const row = (overrides: Partial<Row> = {}): Row => ({
    id: 7,
    slug: 'custom-a1b2c3d4',
    name: 'Bakery',
    baseName: 'Studio',
    effect: null,
    isActive: false,
    isWorking: true,
    hasReservedSettings: false,
    can: { update: true, delete: true, copy: true },
    ...overrides,
});

const studio = row({
    id: null,
    slug: 'studio',
    name: 'Studio',
    baseName: null,
    can: { update: false, delete: false, copy: true },
});

const mountedRoots: Root[] = [];

async function render(
    items: Row[],
    canCreate = true,
    canSuggest = false,
): Promise<HTMLElement> {
    pageProps = {
        items,
        can: { create: canCreate, suggest: canSuggest },
        errors: {},
    };
    const container = document.createElement('main');
    document.body.append(container);
    const root = createRoot(container);
    mountedRoots.push(root);

    await act(async () => {
        root.render(
            <I18nProvider initialPage={initialPage}>
                <AdminThemesIndex />
            </I18nProvider>,
        );
    });

    return container;
}

/** The card with the name as its heading. */
function card(container: HTMLElement, name: string): HTMLElement {
    return Array.from(container.querySelectorAll('h3'))
        .find((heading) => heading.textContent === name)!
        .closest<HTMLElement>('[data-slot="card"]')!;
}

const linkTo = (scope: HTMLElement, name: string) =>
    scope.querySelector(`a[aria-label="${name}"]`)?.getAttribute('href');

async function openMenu(scope: HTMLElement): Promise<HTMLElement[]> {
    const trigger = scope.querySelector<HTMLElement>('[aria-haspopup="menu"]')!;

    await act(async () => {
        trigger.focus();
        trigger.dispatchEvent(
            new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }),
        );
    });

    return Array.from(document.querySelectorAll('[role="menuitem"]'));
}

beforeEach(() => vi.clearAllMocks());

afterEach(async () => {
    await act(async () => {
        mountedRoots.splice(0).forEach((root) => root.unmount());
    });
    document.body.replaceChildren();
});

describe('list of themes', () => {
    it('separates own themes from the ready-made ones, which are only copied', async () => {
        const container = await render([studio, row()]);

        expect(
            Array.from(container.querySelectorAll('h2, h3')).map(
                (heading) => heading.textContent,
            ),
        ).toEqual([
            'admin.themes.index.own',
            'admin.themes.index.sampleHeading',
            'Bakery',
            'admin.themes.index.builtIn',
            'admin.themes.index.sampleHeading',
            'Studio',
        ]);
        expect(linkTo(card(container, 'Bakery'), 'Edit theme: Bakery')).toBe(
            '/admin/themes/7/edit',
        );
        expect(linkTo(card(container, 'Studio'), 'Copy theme: Studio')).toBe(
            '/admin/themes/create?source=studio',
        );
        expect(
            card(container, 'Studio').querySelector('[aria-haspopup]'),
        ).toBeNull();
    });

    it('names the state of a theme in words', async () => {
        const container = await render([
            studio,
            row({
                isActive: true,
                can: { update: true, delete: false, copy: true },
            }),
            row({
                id: 8,
                slug: 'custom-b',
                name: 'Autumn',
                baseName: null,
                isWorking: false,
                can: { update: true, delete: true, copy: false },
            }),
            row({
                id: 9,
                slug: 'custom-c',
                name: 'Spring',
                isWorking: false,
                can: { update: true, delete: true, copy: false },
            }),
        ]);
        const active = card(container, 'Bakery');
        const broken = card(container, 'Autumn');
        const outdated = card(container, 'Spring');

        expect(active.textContent).toContain('admin.themes.index.onSite');
        expect(active.textContent).toContain('admin.themes.index.activeHint');

        expect(broken.textContent).toContain('admin.themes.index.broken');
        expect(broken.textContent).toContain('admin.themes.index.baseMissing');
        expect(broken.querySelector('[data-appearance-preview]')).toBeNull();
        expect(broken.querySelector('a')).toBeNull();

        // Saving it again drops the settings that are gone.
        expect(outdated.textContent).toContain('admin.themes.index.outdated');
        expect(linkTo(outdated, 'Edit theme: Spring')).toBe(
            '/admin/themes/9/edit',
        );
    });

    it('asks before it deletes a theme', async () => {
        const container = await render([studio, row()]);
        const items = await openMenu(card(container, 'Bakery'));
        expect(items.map((item) => item.textContent)).toEqual([
            'admin.themes.index.copy',
            'admin.themes.index.delete',
        ]);

        await act(async () => items[1].click());
        // The menu closes first.
        const dialog = await vi.waitFor(async () => {
            await act(async () => {});

            return document.querySelector('[role="dialog"]') ?? expect.fail();
        });
        expect(dialog.textContent).toContain('Delete the theme “Bakery”?');
        expect(deleteMock).not.toHaveBeenCalled();

        await act(async () =>
            Array.from(dialog.querySelectorAll('button'))
                .find(
                    (node) =>
                        node.textContent === 'admin.themes.index.deleteConfirm',
                )!
                .click(),
        );
        expect(deleteMock.mock.lastCall![0]).toBe('/admin/themes/7');
    });

    it('offers an account that may only look nothing else', async () => {
        const nothing = { update: false, delete: false, copy: false };
        const container = await render(
            [{ ...studio, can: nothing }, row({ can: nothing })],
            false,
        );

        // Without the sample, whose button is only a picture.
        const controls = Array.from(
            container.querySelectorAll('a, button'),
        ).filter((node) => node.closest('[data-appearance-preview]') === null);

        expect(controls.map((node) => node.getAttribute('aria-label'))).toEqual(
            ['View theme: Bakery'],
        );
    });

    it('says what to do without own themes', async () => {
        const container = await render([studio]);

        expect(
            container.querySelector('[data-slot="card"]')?.textContent,
        ).toContain('admin.themes.index.emptyTitle');
    });

    it('says why a theme with settings of the site builder stays', async () => {
        const reserved = {
            isActive: true,
            hasReservedSettings: true,
            can: { update: true, delete: false, copy: true },
        };
        const text = (container: HTMLElement) =>
            card(container, 'Bakery').textContent;

        expect(text(await render([row(reserved)]))).toContain(
            'advanced.deleteReserved',
        );
        // Another theme on the site would not help.
        expect(document.body.textContent).not.toContain('index.activeHint');
    });

    it('sends a client with a broken theme of the site builder to them', async () => {
        const container = await render([
            row({
                isWorking: false,
                hasReservedSettings: true,
                can: { update: true, delete: false, copy: false },
            }),
        ]);
        const broken = card(container, 'Bakery');

        expect(broken.textContent).toContain('index.brokenReserved');
        // Opening and saving it would not repair it.
        expect(broken.textContent).not.toContain('index.outdated');
        // Nothing to do here, so no menu that opens empty.
        expect(broken.querySelector('[aria-haspopup="menu"]')).toBeNull();
    });

    it('offers a proposal from a description only when it is available', async () => {
        const opener = (container: HTMLElement) =>
            Array.from(container.querySelectorAll('button')).find(
                (node) => node.textContent === 'admin.themes.proposal.open',
            );

        expect(opener(await render([studio]))).toBeUndefined();

        const button = opener(await render([studio], true, true))!;
        await act(async () => {
            button.focus();
            button.click();
        });
        const dialog = document.querySelector('[role="dialog"]')!;
        const field = dialog.querySelector('textarea')!;
        expect(
            document.getElementById(dialog.getAttribute('aria-labelledby')!)
                ?.textContent,
        ).toBe('admin.themes.proposal.title');
        expect(field.labels?.[0].textContent).toContain(
            'admin.themes.proposal.text',
        );

        await act(async () => {
            dialog
                .querySelector<HTMLButtonElement>(
                    '[aria-label="actions.close"]',
                )!
                .click();
        });
        await vi.waitFor(() => expect(document.activeElement).toBe(button));
        expect(document.querySelector('[role="dialog"]')).toBeNull();
    });
});
