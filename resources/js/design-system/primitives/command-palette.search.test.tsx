import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { FileText, LayoutGrid } from 'lucide-react';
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
import {
    CommandPalette,
    type CommandPaletteItem,
    type CommandPaletteSearch,
} from './command-palette';

const visit = vi.fn();

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: {} }),
    router: {
        on: () => () => {},
        visit: (...args: unknown[]) => visit(...args),
    },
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

const navigation: CommandPaletteItem[] = [
    {
        id: 'dashboard',
        label: 'Dashboard',
        group: 'Navigation',
        href: '/admin',
        icon: LayoutGrid,
    },
];

const indexOnly: CommandPaletteItem[] = [
    {
        id: 'settings-theme',
        label: 'Theme',
        group: 'Navigation',
        description: 'Site settings',
        href: '/admin/site-settings#section-theme',
        icon: LayoutGrid,
        searchOnly: true,
        keywords: ['colours'],
    },
];

const found: CommandPaletteItem[] = [
    {
        id: 'pages-7',
        label: 'Bakery offer',
        description: 'EN · offer',
        group: 'Pages',
        href: '/admin/pages/7/edit',
        icon: FileText,
    },
];

const mountedRoots: Root[] = [];

async function render(
    search: CommandPaletteSearch,
    items: CommandPaletteItem[] = navigation,
): Promise<void> {
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    mountedRoots.push(root);

    await act(async () => {
        root.render(
            <I18nProvider initialPage={initialPage}>
                <CommandPalette
                    open
                    onOpenChange={() => {}}
                    items={items}
                    search={search}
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

async function waitForSearch(): Promise<void> {
    await act(async () => {
        await vi.advanceTimersByTimeAsync(250);
    });
}

function optionLabels(): string[] {
    return Array.from(document.querySelectorAll('[role="option"]')).map(
        (option) => option.textContent ?? '',
    );
}

const labels = { loading: 'Searching…', error: 'Search is unavailable.' };

beforeEach(() => {
    vi.useFakeTimers();
});

afterEach(() => {
    for (const root of mountedRoots.splice(0)) {
        act(() => root.unmount());
    }
    document.body.innerHTML = '';
    vi.useRealTimers();
});

describe('CommandPalette search', () => {
    it('hides index-only items until a query matches them', async () => {
        await render({ load: vi.fn().mockResolvedValue([]), labels }, [
            ...navigation,
            ...indexOnly,
        ]);

        expect(optionLabels()).toEqual(['Dashboard']);

        await type('site settings');
        expect(optionLabels()).toEqual(['ThemeSite settings']);

        await type('colours');
        expect(optionLabels()).toEqual(['ThemeSite settings']);

        await type('nothing-like-this');
        expect(optionLabels()).toEqual([]);
    });

    it('loads records after the delay and lists them after local items', async () => {
        const load = vi.fn().mockResolvedValue(found);
        await render({ load, labels });

        await type('b');
        await waitForSearch();
        expect(load).not.toHaveBeenCalled();

        await type('bakery');
        await waitForSearch();

        expect(load).toHaveBeenCalledTimes(1);
        expect(load.mock.calls[0][0]).toBe('bakery');
        expect(optionLabels()).toEqual(['Bakery offerEN · offer']);
        expect(document.body.textContent).toContain('Pages');
    });

    it('keeps local items and announces an error when loading fails', async () => {
        const load = vi.fn().mockRejectedValue(new Error('500'));
        await render({ load, labels });

        await type('da');
        await waitForSearch();

        expect(optionLabels()).toEqual(['Dashboard']);
        expect(document.querySelector('[role="status"]')?.textContent).toBe(
            'Search is unavailable.',
        );
    });

    it('aborts the previous request when the query changes', async () => {
        const signals: AbortSignal[] = [];
        const load = vi.fn((_query: string, signal: AbortSignal) => {
            signals.push(signal);

            return new Promise<CommandPaletteItem[]>(() => {});
        });
        await render({ load, labels });

        await type('ba');
        await waitForSearch();
        await type('bak');
        await waitForSearch();

        expect(load).toHaveBeenCalledTimes(2);
        expect(signals[0].aborted).toBe(true);
        expect(signals[1].aborted).toBe(false);
    });
});

function entry(
    label: string,
    extra: Partial<CommandPaletteItem> = {},
): CommandPaletteItem {
    return {
        id: label,
        label,
        group: 'Navigation',
        href: '/admin',
        icon: LayoutGrid,
        ...extra,
    };
}

function headings(): string[] {
    return Array.from(
        document.querySelectorAll('[role="listbox"] [role="presentation"]'),
    )
        .filter((node) => !node.querySelector('[role="option"]'))
        .map((node) => node.textContent ?? '');
}

describe('CommandPalette matching', () => {
    const search = { load: vi.fn().mockResolvedValue([]), labels };

    it('finds entries without diacritics', async () => {
        await render(search, [entry('Strony'), entry('Użytkownicy')]);

        await type('uzytk');
        expect(optionLabels()).toEqual(['Użytkownicy']);

        await type('UŻYTK');
        expect(optionLabels()).toEqual(['Użytkownicy']);
    });

    it('matches words in any order', async () => {
        await render(search, [
            entry('Motyw', { description: 'Ustawienia strony' }),
            entry('Ustawienia AI'),
        ]);

        await type('  ustaw   motyw ');
        expect(optionLabels()).toEqual(['MotywUstawienia strony']);
    });

    it('puts label matches before keyword matches', async () => {
        await render(search, [
            entry('Trash', { keywords: ['user files'] }),
            entry('All users'),
            entry('Audit', { keywords: ['user actions'] }),
            entry('Users'),
        ]);

        await type('user');
        expect(optionLabels()).toEqual([
            'Users',
            'All users',
            'Trash',
            'Audit',
        ]);
    });

    it('shows the parent of a sub-entry', async () => {
        await render(search, [
            entry('Newsletter'),
            entry('Sending settings', { description: 'Newsletter' }),
        ]);

        await type('sending');
        expect(optionLabels()).toEqual(['Sending settingsNewsletter']);
    });

    it('shows the navigation heading once', async () => {
        await render(search, [
            entry('Alpha site'),
            entry('Site help', { group: 'Help' }),
            entry('Site'),
        ]);

        await type('site');
        expect(headings()).toEqual(['Help', 'Navigation']);
        expect(optionLabels()).toEqual(['Site help', 'Site', 'Alpha site']);
    });

    it('shows children of the matched parent', async () => {
        await render(search, [
            entry('Newsletter'),
            entry('Sending settings', {
                description: 'Newsletter',
                searchOnly: true,
            }),
            entry('Pages'),
        ]);

        await type('newsletter');
        expect(optionLabels()).toEqual([
            'Newsletter',
            'Sending settingsNewsletter',
        ]);
    });

    it('does not match the group heading', async () => {
        await render(search, [entry('Pages')]);

        await type('navig');
        expect(optionLabels()).toEqual([]);
    });

    it('keeps the order of loaded records after the local entries', async () => {
        const load = vi.fn().mockResolvedValue([
            { ...found[0], id: 'a', label: 'Old bakery', description: null },
            { ...found[0], id: 'b', label: 'Bakery', description: null },
        ]);
        await render({ load, labels }, [entry('Bakery shop')]);

        await type('bakery');
        await waitForSearch();

        expect(optionLabels()).toEqual(['Bakery shop', 'Old bakery', 'Bakery']);
    });

    it('lists a record without an address, but opens nothing', async () => {
        await render({
            load: async () => [{ ...found[0], href: null }],
            labels,
        });
        await type('bakery');
        await waitForSearch();

        const option = document.querySelector<HTMLElement>('[role="option"]')!;
        expect(option.textContent).toContain('Bakery offer');
        expect(option.getAttribute('aria-disabled')).toBe('true');

        visit.mockClear();
        await act(async () => option.click());
        await act(async () => {
            input().dispatchEvent(
                new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }),
            );
        });

        expect(visit).not.toHaveBeenCalled();
    });
});
