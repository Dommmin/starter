import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { act, type ReactNode } from 'react';
import { createRoot, hydrateRoot, type Root } from 'react-dom/client';
import { renderToString } from 'react-dom/server';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { I18nProvider } from '@/i18n';
import AdminThemesCreate from './create';
import {
    CSS_EXAMPLE,
    CSS_SLOTS,
    CSS_SLOTS_MISSING_ON_PHOTO,
} from './css-slots';
import AdminThemesEdit from './edit';
// Colours are what a person types here, not styling, so they are data.
import colors from './theme-form.fixture.json';
import { perMode } from './theme-overrides';

type Editor = App.Data.Admin.Themes.ThemeEditorData;
type Settings = App.Data.Admin.Themes.ThemeSettingsData;
type Failure = App.Data.Admin.Themes.ContrastFailureData;
type Answer = App.Data.Admin.Themes.ThemeDraftPreviewData;
type Errors = Record<string, string>;
type Colors = Record<string, string>;
type VisitOptions = {
    onStart?: () => void;
    onFinish?: () => void;
    onFlash?: (flash: Record<string, unknown>) => void;
    onSuccess?: (page: unknown) => void;
    onError?: (errors: Errors) => void;
};
type BeforeVisit = (event: {
    detail: { visit: { method: string; url: URL; prefetch: boolean } };
    preventDefault: () => void;
}) => void;

const submitMock = vi.fn();
const postMock = vi.fn();
const visitMock = vi.fn<(url: string, options: VisitOptions) => void>();
const rememberMock = vi.fn();
let remembered: Record<string, unknown> = {};
let beforeVisit: BeforeVisit[] = [];
/** Answer of the server to the next save. */
let nextSave: { errors?: Errors; flash?: Record<string, unknown> } = {};
let pageErrors: Errors = {};
/** Set to make the next saves wait until `finishSave`. */
let isSaveHeld = false;
let finishSave: () => Promise<void> = async () => {};
let editorProps: Editor;
const pageListeners = new Set<() => void>();

/** Requests of the live preview, answered by hand. */
let asked: {
    body: {
        settings: Settings;
        theme_id?: number;
        source?: string;
        overrides?: Record<'light' | 'dark', Record<string, string>>;
    };
    answer: (answer: Partial<Answer>) => Promise<void>;
    fail: () => Promise<void>;
}[] = [];

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');

    return {
        useForm: <Data extends object>(initial: Data) => {
            const [data, setData] = React.useState(initial);
            const [processing, setProcessing] = React.useState(false);
            const transform = React.useRef<(value: Data) => unknown>(
                (value) => value,
            );

            return {
                data,
                processing,
                setData,
                transform: (callback: (value: Data) => unknown) => {
                    transform.current = callback;
                },
                submit: (
                    route: { url: string; method: string },
                    options: VisitOptions,
                ) => {
                    submitMock(route, transform.current(data));

                    const answer = () => {
                        pageErrors = nextSave.errors ?? {};
                        pageListeners.forEach((listener) => listener());
                        options.onFlash?.(nextSave.flash ?? {});

                        if (nextSave.errors) {
                            options.onError?.(nextSave.errors);
                        } else {
                            options.onSuccess?.({ props: editorProps });
                        }
                    };

                    if (!isSaveHeld) {
                        answer();

                        return;
                    }

                    setProcessing(true);
                    finishSave = async () => {
                        await act(async () => answer());
                        await act(async () => setProcessing(false));
                    };
                },
            };
        },
        useHttp: () => {
            const transform = React.useRef<() => unknown>(() => null);

            return {
                transform: (callback: () => unknown) => {
                    transform.current = callback;
                },
                post: () =>
                    new Promise((resolve, reject) => {
                        asked.push({
                            body: transform.current() as never,
                            answer: (answer) =>
                                act(async () =>
                                    resolve({
                                        css: '',
                                        failures: [],
                                        ...answer,
                                    }),
                                ),
                            fail: () =>
                                act(async () => reject(new Error('offline'))),
                        });
                    }),
            };
        },
        usePage: () => {
            const [, rerender] = React.useReducer(
                (count: number) => count + 1,
                0,
            );
            React.useEffect(() => {
                pageListeners.add(rerender);

                return () => void pageListeners.delete(rerender);
            }, []);

            return { props: { ...editorProps, errors: pageErrors } };
        },
        router: {
            restore: (key: string) => remembered[key],
            remember: (...args: unknown[]) => rememberMock(...args),
            post: (...args: unknown[]) => postMock(...args),
            visit: (url: string, options: VisitOptions) =>
                visitMock(url, options),
            delete: vi.fn(),
            on: (event: string, listener: BeforeVisit) => {
                if (event === 'before') {
                    beforeVisit.push(listener);
                }

                return () => {
                    beforeVisit = beforeVisit.filter(
                        (other) => other !== listener,
                    );
                };
            },
        },
        Head: () => null,
        Link: ({
            href,
            children,
        }: {
            href: string | { url: string };
            children: ReactNode;
        }) => (
            <a href={typeof href === 'string' ? href : href.url}>{children}</a>
        ),
    };
});

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

/** A value of the light and one of the dark mode. */
const modes = <Value,>(first: Value, second: Value) =>
    perMode((mode) => (mode === 'light' ? first : second));

const asInBase: Settings = {
    primary: null,
    background: null,
    text: null,
    layout: null,
    headingFont: null,
    bodyFont: null,
    radius: null,
    effect: null,
};

const bakery = {
    id: 7,
    slug: 'custom-a1b2c3d4',
    name: 'Bakery',
    settings: { ...asInBase, primary: colors.saved },
    version: 'v1',
    isActive: false,
    hasReservedSettings: false,
    advanced: null,
};

function makeEditor(overrides: Partial<Editor> = {}): Editor {
    return {
        theme: bakery,
        source: null,
        draft: null,
        base: {
            slug: 'studio',
            name: 'Studio',
            colors: colors.base,
            effect: null,
            layout: 'default',
        },
        options: {
            fonts: [{ value: 'inter', label: 'Inter' }],
            radii: ['none', 'small'],
            effects: ['none', 'snow'],
            layouts: [
                {
                    value: 'clinic',
                    setsHeadingFont: false,
                    setsBodyFont: false,
                    setsRadius: true,
                },
                {
                    value: 'editorial',
                    setsHeadingFont: true,
                    setsBodyFont: false,
                    setsRadius: true,
                },
            ],
        },
        previewSlug: 'custom-a1b2c3d4',
        can: { update: true, delete: true, copy: true },
        advanced: null,
        ...overrides,
    };
}

const newCopy: Partial<Editor> = {
    theme: null,
    source: {
        slug: 'ocean',
        name: 'Ocean',
        settings: asInBase,
        hasReservedSettings: false,
        advanced: null,
    },
    previewSlug: 'custom-00000000',
};

const initialPage = {
    props: {
        i18n: {
            area: 'admin',
            locale: 'en',
            defaultLocale: 'en',
            // The texts that carry values; every other key shows as itself.
            messages: {
                admin: {
                    themes: {
                        advanced: {
                            slotsHint: 'Missing on photos: :names',
                            ownCount: 'Own :light and :dark',
                            pair: ':front on :back :ratio (:mode)',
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

const failure = (front: string, mode: Failure['mode'] = 'light'): Failure => ({
    mode,
    front,
    back: '--background',
    ratio: 1.61,
    minimum: 4.5,
});

/** Constructed stylesheet that shows its text. */
class FakeSheet {
    css = '';
    cssRules = [];

    replaceSync(css: string) {
        this.css = css;
    }
}

const foreignSheet = new FakeSheet();
const adoptedCss = () =>
    (document.adoptedStyleSheets as unknown as FakeSheet[]).map(
        (sheet) => sheet.css,
    );

const mountedRoots: Root[] = [];

async function render(node: ReactNode): Promise<HTMLElement> {
    const container = document.createElement('main');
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

/** Opens the editor with the first answer of the live preview. */
async function openEditor(
    overrides: Partial<Editor> = {},
    answer: Partial<Answer> = {},
): Promise<HTMLElement> {
    editorProps = makeEditor(overrides);
    const container = await render(
        editorProps.theme === null ? (
            <AdminThemesCreate />
        ) : (
            <AdminThemesEdit />
        ),
    );
    await wait(0);
    await asked[0]?.answer(answer);

    return container;
}

const wait = (time: number) =>
    act(async () => void vi.advanceTimersByTime(time));

async function unmountAll() {
    await act(async () => {
        mountedRoots.splice(0).forEach((root) => root.unmount());
    });
}

function field(name: string): HTMLInputElement {
    return document.querySelector<HTMLInputElement>(
        `form input[name="${name}"]`,
    )!;
}

async function type(name: string, value: string) {
    const input = field(name);

    await act(async () => {
        input.focus();
        Object.getOwnPropertyDescriptor(
            HTMLInputElement.prototype,
            'value',
        )!.set!.call(input, value);
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
}

/** The select behind a choice; the browser fills it in and submits it. */
const choice = (name: string) =>
    document.querySelector<HTMLSelectElement>(`form select[name="${name}"]`)!;

const optionsOf = (name: string) =>
    Array.from(choice(name).options)
        .map((option) => option.textContent ?? '')
        .filter((label) => label !== '')
        .map((label) => label.replace('admin.themes.editor.', ''));

async function choose(name: string, value: string) {
    await act(async () => {
        choice(name).value = value;
        choice(name).dispatchEvent(new Event('change', { bubbles: true }));
    });
}

function button(label: string): HTMLButtonElement {
    return Array.from(document.querySelectorAll('button')).find(
        (node) => node.textContent === `admin.themes.${label}`,
    )!;
}

const click = (label: string) => act(async () => button(label).click());

const save = () =>
    act(async () =>
        document
            .querySelector('form')!
            .dispatchEvent(
                new Event('submit', { bubbles: true, cancelable: true }),
            ),
    );

/** Titles of the messages about readability, in order. */
const advice = () =>
    Array.from(document.querySelectorAll('form [role="alert"]'))
        .map((node) => node.textContent ?? '')
        .filter((message) => message.includes('.unreadable.'))
        .map((message) => message.split('.').at(-1));

beforeEach(() => {
    vi.useFakeTimers();
    vi.stubGlobal('CSSStyleSheet', FakeSheet);
    Object.defineProperty(document, 'adoptedStyleSheets', {
        configurable: true,
        writable: true,
        value: [foreignSheet],
    });
    vi.stubGlobal('matchMedia', undefined);
    remembered = {};
    beforeVisit = [];
    nextSave = {};
    pageErrors = {};
    isSaveHeld = false;
    asked = [];
});

afterEach(async () => {
    await unmountAll();
    document.body.replaceChildren();
    vi.useRealTimers();
    vi.unstubAllGlobals();
    vi.clearAllMocks();
    Reflect.deleteProperty(document, 'adoptedStyleSheets');
});

describe('live preview', () => {
    it('updates the preview after a colour change', async () => {
        await openEditor({}, { css: 'first' });
        expect(adoptedCss()).toEqual(['', 'first']);

        for (const step of colors.steps) {
            await type('primary', step);
            await wait(150);
        }

        expect(asked).toHaveLength(1);
        await wait(50);
        expect(asked).toHaveLength(2);
        expect(asked[1].body).toEqual({
            theme_id: 7,
            settings: { ...asInBase, primary: colors.steps[2] },
        });

        // The previous look stays until the new one is here.
        expect(adoptedCss()).toEqual(['', 'first']);
        await asked[1].answer({ css: 'second' });
        expect(adoptedCss()).toEqual(['', 'second']);

        await wait(1000);
        expect(asked).toHaveLength(2);
    });

    it('never replaces a newer answer with a late one', async () => {
        await openEditor();

        await type('primary', colors.steps[0]);
        await wait(200);
        await type('primary', colors.steps[1]);
        await wait(200);

        await asked[2].answer({ css: 'newer' });
        await asked[1].answer({
            css: 'late',
            failures: [failure('--foreground')],
        });

        expect(adoptedCss()).toEqual(['', 'newer']);
        expect(advice()).toEqual([]);
    });

    it('does not take an older verdict for one about the newest colours', async () => {
        const container = await openEditor();

        await type('primary', colors.steps[0]);
        await wait(200);
        await type('primary', colors.steps[1]);
        await wait(200);
        await asked[2].fail();
        await asked[1].answer({ failures: [failure('--foreground')] });

        expect(container.textContent).toContain('editor.notChecked');
        expect(advice()).toEqual([]);
    });

    it('keeps the last sample after a failed request and still saves', async () => {
        const container = await openEditor({}, { css: 'first' });

        await type('primary', colors.steps[0]);
        await wait(200);
        await asked[1].fail();

        expect(adoptedCss()).toEqual(['', 'first']);
        expect(
            container.querySelector('[data-appearance-preview]'),
        ).not.toBeNull();
        // The old verdict is not about these colours.
        expect(container.textContent).toContain('editor.notChecked');
        expect(container.textContent).not.toContain('editor.readable');

        await save();
        expect(submitMock).toHaveBeenCalledOnce();
    });

    it('takes its styles away with the screen and leaves the others', async () => {
        await openEditor({}, { css: 'first' });
        await unmountAll();

        expect(document.adoptedStyleSheets).toEqual([foreignSheet]);
    });

    it('works without styles where the browser cannot add them', async () => {
        vi.stubGlobal('CSSStyleSheet', class {});
        await openEditor({}, { css: 'first' });

        expect(document.adoptedStyleSheets).toEqual([foreignSheet]);
        await save();
        expect(submitMock).toHaveBeenCalledOnce();
    });

    it('shows the sample in the light or the dark mode', async () => {
        const container = await openEditor();
        const sample = () =>
            container.querySelector(
                '[role="tabpanel"]:not([hidden]) [data-appearance-preview]',
            )!;

        expect(sample().getAttribute('data-theme')).toBe('custom-a1b2c3d4');
        expect(sample().getAttribute('data-mode')).toBe('light');

        const dark = Array.from(
            container.querySelectorAll<HTMLElement>('[role="tab"]'),
        )[1];
        await act(async () => dark.focus());

        expect(sample().getAttribute('data-mode')).toBe('dark');
        // A panel that only is empty would still move the sample down.
        expect(
            container.querySelectorAll('[role="tabpanel"][hidden]'),
        ).toHaveLength(1);
    });
});

describe('colours', () => {
    it('accepts a typed hex value and announces an invalid one', async () => {
        const container = await openEditor();

        await type('primary', colors.typed);
        await act(async () => field('primary').blur());
        expect(field('primary').value).toBe(colors.written);
        await wait(200);
        expect(asked[1].body.settings.primary).toBe(colors.written);

        await type('primary', colors.invalid);
        await wait(1000);
        expect(asked).toHaveLength(2);
        // Not while it is being typed.
        expect(field('primary').getAttribute('aria-invalid')).toBeNull();

        await act(async () => field('primary').blur());
        expect(field('primary').value).toBe(colors.invalid);
        expect(field('primary').getAttribute('aria-invalid')).toBe('true');
        expect(
            container.querySelector('form [role="alert"]')?.textContent,
        ).toBe('admin.themes.editor.invalidColor');
        expect(button('editor.seeOnSite').disabled).toBe(true);
    });

    it('does not save an invalid colour and leads to it', async () => {
        const container = await openEditor();
        await type('text', colors.invalid);
        await act(async () => field('name').focus());

        await save();

        expect(submitMock).not.toHaveBeenCalled();
        expect(document.activeElement).toBe(field('text'));
        expect(
            container.querySelector(`a[href="#${field('text').id}"]`),
        ).not.toBeNull();
    });

    it('tells a colour of the base from a chosen one and restores it', async () => {
        await openEditor();
        const hint = (name: string) =>
            document.getElementById(
                field(name).getAttribute('aria-describedby')!,
            )?.textContent;

        expect(hint('primary')).toBe('admin.themes.editor.ownColor');
        expect(hint('background')).toBe('admin.themes.editor.asInBase');

        await click('editor.resetColor');

        expect(hint('primary')).toBe('admin.themes.editor.asInBase');
        expect(field('primary').value).toBe(colors.base.primary);
        await save();
        expect(submitMock.mock.lastCall![1].settings.primary).toBeNull();
    });
});

describe('readability', () => {
    /** A look nobody has saved yet; the saved one may stay as it is. */
    const changed: Partial<Editor> = {
        draft: {
            name: 'Bakery',
            settings: { ...asInBase, primary: colors.drafted },
            version: 'v1',
            advanced: null,
        },
    };

    it('names the unreadable pair in plain words and blocks saving', async () => {
        const container = await openEditor(changed, {
            failures: [
                failure('--foreground'),
                failure('--card-foreground'),
                failure('--surface-emphasis-foreground'),
            ],
        });

        expect(advice()).toEqual(['text']);
        expect(container.textContent).not.toMatch(/--|1\.61|4\.5/);

        const scroll = vi.spyOn(Element.prototype, 'scrollIntoView');
        await save();
        expect(submitMock).not.toHaveBeenCalled();
        expect(document.activeElement).toBe(field('text'));
        // The sticky bar must not hide the reason.
        expect((scroll.mock.contexts.at(-1) as Element).textContent).toContain(
            '.unreadable.text',
        );
    });

    it.each([
        [['--status-danger', '--status-warning'], ['messages'], 'background'],
        [['--surface-emphasis-foreground'], ['highlight'], 'text'],
        [['--accent-foreground', '--ring'], ['elements'], 'primary'],
        [
            ['--input', '--status-info', '--foreground'],
            ['text', 'messages', 'elements'],
            'text',
        ],
    ])(
        'explains %j once per cause',
        async (fronts, expected, fieldToCorrect) => {
            await openEditor(changed, {
                failures: fronts.map((front) => failure(front)),
            });

            expect(advice()).toEqual(expected);
            await save();
            expect(document.activeElement).toBe(field(fieldToCorrect));
        },
    );

    it('explains the dark mode, whose colours nobody sets here, once', async () => {
        await openEditor(changed, {
            failures: [
                failure('--foreground', 'dark'),
                failure('--status-danger', 'dark'),
            ],
        });

        expect(advice()).toEqual(['dark']);
        await save();
        expect(document.activeElement).toBe(field('primary'));
    });

    it('says next to the save button why it does not save', async () => {
        await openEditor({ theme: { ...bakery, isActive: true } });
        const bar = () => button('editor.saveActive').parentElement!;
        expect(bar().textContent).not.toContain('editor.unreadableNote');

        await type('text', colors.steps[0]);
        await wait(200);
        await asked[1].answer({ failures: [failure('--foreground')] });

        expect(bar().textContent).toContain('editor.unreadableNote');
        // Nothing can be published now, and the bar covers the form.
        expect(bar().textContent).not.toContain('editor.activeWarning');
    });

    it('lets the server decide while the verdict is about older colours', async () => {
        await openEditor({}, { failures: [failure('--foreground')] });

        await type('text', colors.steps[0]);
        await save();

        expect(submitMock).toHaveBeenCalledOnce();
    });

    it('explains a refusal of the server the same way', async () => {
        const container = await openEditor();
        nextSave = {
            errors: { contrast: 'Generic sentence.' },
            flash: { contrastFailures: [failure('--status-danger')] },
        };

        await save();

        expect(advice()).toEqual(['messages']);
        expect(container.textContent).not.toContain('Generic sentence.');
        expect(document.activeElement).toBe(field('background'));

        // Another colour is another question.
        await type('background', colors.steps[0]);
        expect(advice()).toEqual([]);
    });
});

describe('saving', () => {
    it('sends the settings with null for "as in the base"', async () => {
        await openEditor();
        await type('name', 'Cafe');
        await save();

        expect(submitMock).toHaveBeenCalledWith(
            expect.objectContaining({ url: '/admin/themes/7', method: 'put' }),
            {
                name: 'Cafe',
                version: 'v1',
                settings: { ...asInBase, primary: colors.saved },
            },
        );
    });

    it('names the copied theme when it saves a new one', async () => {
        await openEditor(newCopy);
        await type('name', 'Bakery');
        await save();

        expect(submitMock).toHaveBeenCalledWith(
            expect.objectContaining({ url: '/admin/themes', method: 'post' }),
            { name: 'Bakery', source: 'ocean', settings: asInBase },
        );
        expect(asked[0].body).toEqual({ source: 'ocean', settings: asInBase });
    });

    it('warns that saving the active theme publishes it', async () => {
        const container = await openEditor({
            theme: { ...bakery, isActive: true },
            can: { update: true, delete: false, copy: true },
        });
        const submit = button('editor.saveActive');

        expect(submit.type).toBe('submit');
        // In the same bar, so nobody sees the button without the warning.
        expect(submit.parentElement!.textContent).toContain(
            'admin.themes.editor.activeWarning',
        );
        expect(button('editor.save')).toBeUndefined();
        expect(button('editor.delete')).toBeUndefined();
        expect(container.textContent).toContain('editor.activeNote');
        expect(
            container.querySelector('a[href$="#section-theme"]')?.textContent,
        ).toBe('admin.themes.editor.settingsLink');
    });

    it('saves once and moves the focus only after the answer', async () => {
        await openEditor();
        isSaveHeld = true;
        nextSave = { errors: { name: 'Enter a name.' } };
        await act(async () => field('text').focus());

        await save();
        await save();

        expect(submitMock).toHaveBeenCalledOnce();
        for (const name of ['name', 'primary', 'background', 'text']) {
            expect(field(name).disabled).toBe(true);
        }
        expect(document.activeElement).not.toBe(field('name'));

        await finishSave();

        expect(field('name').disabled).toBe(false);
        expect(document.activeElement).toBe(field('name'));
    });

    it('waits with the focus after a refusal of the colours too', async () => {
        await openEditor();
        isSaveHeld = true;
        nextSave = {
            errors: { contrast: 'Generic sentence.' },
            flash: { contrastFailures: [failure('--foreground')] },
        };

        await save();
        expect(document.activeElement).not.toBe(field('text'));

        await finishSave();
        expect(document.activeElement).toBe(field('text'));
    });

    it('marks the fields the server refused', async () => {
        await openEditor();
        nextSave = {
            errors: { name: 'Enter a name.', theme: 'The base is gone.' },
        };
        await save();

        expect(field('name').getAttribute('aria-invalid')).toBe('true');
        expect(document.activeElement).toBe(field('name'));
        expect(document.querySelector('form')!.textContent).toContain(
            'The base is gone.',
        );
    });
});

describe('unsaved changes', () => {
    const draft = {
        name: 'Draft',
        settings: { ...asInBase, primary: colors.drafted },
        version: 'v0',
        advanced: null,
    };

    it('starts from the draft and says so', async () => {
        const container = await openEditor({ draft });

        expect(field('name').value).toBe('Draft');
        expect(field('primary').value).toBe(colors.drafted);
        expect(container.textContent).toContain('editor.unsavedTitle');
    });

    it('stops mentioning them once they are saved', async () => {
        const container = await openEditor({ draft });
        editorProps = makeEditor({
            theme: { ...bakery, ...draft, version: 'v2' },
        });
        await save();
        await type('name', 'Another');

        expect(container.textContent).not.toContain('editor.unsavedTitle');
    });

    it('does not mention changes that nobody made', async () => {
        const container = await openEditor({
            draft: { ...draft, name: 'Bakery', settings: bakery.settings },
        });

        expect(container.textContent).not.toContain('editor.unsavedTitle');
    });

    it('sends the version of the draft with both a save and a look at the site', async () => {
        await openEditor({ draft });

        await click('editor.seeOnSite');
        expect(postMock).toHaveBeenCalledWith(
            '/admin/themes/draft',
            {
                theme_id: 7,
                name: draft.name,
                settings: draft.settings,
                version: draft.version,
            },
            expect.anything(),
        );

        await save();
        expect(submitMock.mock.lastCall![1].version).toBe('v0');
    });

    it('brings back the values of the history entry, with their version', async () => {
        await openEditor();
        await type('primary', colors.drafted);
        await click('editor.seeOnSite');

        const [values, key] = rememberMock.mock.lastCall!;
        await unmountAll();
        document.body.replaceChildren();
        remembered = { [key]: values };

        // Meanwhile somebody saved the theme.
        await openEditor({ theme: { ...bakery, version: 'v2' } });

        expect(field('primary').value).toBe(colors.drafted);
        await save();
        expect(submitMock.mock.lastCall![1].version).toBe('v1');
    });

    it('looks at a new theme on the site before it has a name', async () => {
        await openEditor(newCopy);
        await click('editor.seeOnSite');

        expect(postMock.mock.lastCall![1]).toEqual({
            source: 'ocean',
            name: null,
            settings: asInBase,
        });
    });

    it('asks before leaving, but not before a look at the site', async () => {
        const confirm = vi.fn(() => false);
        vi.stubGlobal('confirm', confirm);
        await openEditor();
        expect(beforeVisit).toHaveLength(0);

        await type('name', 'Cafe');
        const preventDefault = vi.fn();
        const visit = (method: string, path: string) =>
            beforeVisit.forEach((listener) =>
                listener({
                    detail: {
                        visit: {
                            method,
                            url: new URL(path, window.location.href),
                            prefetch: false,
                        },
                    },
                    preventDefault,
                }),
            );

        visit('post', '/admin/themes/draft');
        expect(confirm).not.toHaveBeenCalled();
        visit('get', '/admin/pages');
        expect(confirm).toHaveBeenCalledWith('admin.themes.editor.leave');
        expect(preventDefault).toHaveBeenCalledOnce();
    });
});

describe('conflict', () => {
    it('loads the newer version from the saved theme, not from the draft', async () => {
        const draft = {
            name: 'Draft',
            settings: { ...asInBase, primary: colors.drafted },
            version: 'v0',
            advanced: null,
        };
        await openEditor({ draft });
        nextSave = { errors: { conflict: 'Changed.' } };
        await save();
        expect(document.querySelector('[role="dialog"]')).not.toBeNull();

        await click('editor.conflictReload');
        const [url, options] = visitMock.mock.lastCall!;
        expect(url).toBe('/admin/themes/7/edit');

        const newer = {
            ...bakery,
            name: 'Newer',
            settings: { ...asInBase, primary: colors.newer },
            version: 'v2',
        };
        editorProps = makeEditor({ draft, theme: newer });
        await act(async () => options.onSuccess?.({ props: editorProps }));

        expect(document.querySelector('[role="dialog"]')).toBeNull();
        expect(field('name').value).toBe('Newer');
        expect(field('primary').value).toBe(colors.newer);

        nextSave = {};
        await save();
        expect(submitMock.mock.lastCall![1].version).toBe('v2');
    });

    it('keeps the values and their version when the person goes back to them', async () => {
        await openEditor();
        await type('name', 'Mine');
        nextSave = { errors: { conflict: 'Changed.' } };
        editorProps = makeEditor({ theme: { ...bakery, version: 'v2' } });
        await save();
        await click('editor.conflictBack');

        expect(document.querySelector('[role="dialog"]')).toBeNull();
        expect(field('name').value).toBe('Mine');

        await save();
        expect(submitMock.mock.lastCall![1].version).toBe('v1');
        expect(document.querySelector('[role="dialog"]')).not.toBeNull();
    });
});

describe('advanced part', () => {
    const own = {
        overrides: modes<Colors>({ '--border': colors.override }, {}),
        customCss: 'main { margin: 0 }',
    };
    /** Props of an account with `themes.advanced`. */
    const holder = (
        advanced: typeof own | null = own,
        overrides: Partial<Editor> = {},
    ): Partial<Editor> => ({
        theme: {
            ...bakery,
            // PHP sends an empty map as a list.
            advanced:
                advanced ??
                ({
                    overrides: modes([], []),
                    customCss: null,
                } as never),
        },
        advanced: {
            groups: [
                { id: 'lines', tokens: ['--border', '--ring'] },
                { id: 'surfaces', tokens: ['--card', '--overlay'] },
            ],
            colors: modes<Colors>(
                {
                    '--border': colors.calculated,
                    '--ring': colors.calculated,
                    '--card': colors.calculated,
                    '--overlay': colors.translucent,
                },
                {
                    '--border': colors.newer,
                    '--ring': colors.newer,
                    '--card': colors.newer,
                    '--overlay': colors.translucent,
                },
            ),
        },
        ...overrides,
    });
    const light = (token: string) => `overrides.light.${token}`;
    const dark = (token: string) => `overrides.dark.${token}`;
    const css = () =>
        document.querySelector<HTMLTextAreaElement>(
            'textarea[name="custom_css"]',
        )!;
    /** Whether nothing folded hides the element. */
    const isShown = (element: Element) => element.closest('[hidden]') === null;
    const hint = (name: string) =>
        document.getElementById(
            field(name).getAttribute('aria-describedby')!.split(' ')[0],
        )!.textContent;
    const showDark = () =>
        act(async () =>
            document
                .querySelector<HTMLElement>(
                    'form [role="radio"][value="dark"]',
                )!
                .click(),
        );

    const showLight = () =>
        act(async () =>
            document
                .querySelector<HTMLElement>(
                    'form [role="radio"][value="light"]',
                )!
                .click(),
        );

    async function typeCss(value: string) {
        await act(async () => {
            Object.getOwnPropertyDescriptor(
                HTMLTextAreaElement.prototype,
                'value',
            )!.set!.call(css(), value);
            css().dispatchEvent(new Event('input', { bubbles: true }));
        });
    }

    it('does not exist without the permission', async () => {
        const container = await openEditor();

        expect(css()).toBeNull();
        expect(container.textContent).not.toContain('themes.advanced');
        await save();
        expect(Object.keys(submitMock.mock.lastCall![1]).sort()).toEqual([
            'name',
            'settings',
            'version',
        ]);
        expect(asked[0].body).not.toHaveProperty('overrides');
    });

    it('is folded, unless the theme already has such values', async () => {
        await openEditor(holder(null));
        expect(isShown(css())).toBe(false);
        await unmountAll();
        document.body.replaceChildren();
        asked = [];

        await openEditor(holder());
        expect(isShown(css())).toBe(true);
        expect(css().value).toBe(own.customCss);
    });

    it('tells an own colour from a calculated one and restores it', async () => {
        await openEditor(holder());

        expect(field(light('--border')).value).toBe(colors.override);
        expect(hint(light('--border'))).toBe(
            '--border · admin.themes.editor.light · admin.themes.editor.ownColor',
        );
        expect(field(light('--ring')).value).toBe(colors.calculated);
        expect(hint(light('--ring'))).toBe(
            '--ring · admin.themes.editor.light · admin.themes.advanced.asCalculated',
        );
        expect(hint(light('--overlay'))).toContain(
            '--overlay · admin.themes.editor.light · ',
        );
        // The switch of the mode may be far above the field.
        await showDark();
        expect(hint(dark('--border'))).toBe(
            '--border · admin.themes.editor.dark · admin.themes.advanced.asCalculated',
        );
        await showLight();

        await click('advanced.reset');
        expect(field(light('--border')).value).toBe(colors.calculated);

        await save();
        expect(submitMock.mock.lastCall![1].overrides).toEqual(modes({}, {}));
    });

    it('counts the own colours of both modes on each card', async () => {
        const container = await openEditor(
            holder({
                ...own,
                overrides: modes<Colors>(
                    { '--border': colors.override },
                    { '--border': colors.newer, '--ring': colors.newer },
                ),
            }),
        );

        const counted = 'Own 1 and 2';
        expect(container.textContent).toContain(counted);
        await showDark();
        expect(container.textContent).toContain(counted);
        // Nothing to count on the other card.
        expect(container.textContent!.split('Own ')).toHaveLength(2);
    });

    it('sends a value per mode and previews it', async () => {
        const container = await openEditor(holder());
        expect(asked[0].body.overrides).toEqual(own.overrides);
        expect(asked[0].body).not.toHaveProperty('custom_css');

        await showDark();
        // The sample shows the mode whose colours are being set.
        expect(
            container
                .querySelector(
                    '[role="tabpanel"]:not([hidden]) [data-appearance-preview]',
                )!
                .getAttribute('data-mode'),
        ).toBe('dark');
        await type(dark('--border'), colors.otherOverride);
        await wait(200);

        const overrides = modes<Colors>(
            { '--border': colors.override },
            { '--border': colors.otherOverride },
        );
        expect(asked[1].body.overrides).toEqual(overrides);

        await typeCss('main { margin: 1px }');
        await save();
        expect(submitMock.mock.lastCall![1]).toEqual({
            name: 'Bakery',
            version: 'v1',
            settings: bakery.settings,
            overrides,
            custom_css: 'main { margin: 1px }',
        });
    });

    it('shows the calculated colours of the latest look', async () => {
        await openEditor(holder());
        await type('primary', colors.steps[0]);
        await wait(200);
        await asked[1].answer({
            colors: modes<Colors>(
                { '--ring': colors.steps[0] },
                { '--ring': colors.steps[1] },
            ),
        });

        expect(field(light('--ring')).value).toBe(colors.steps[0]);
        expect(field(light('--border')).value).toBe(colors.override);
    });

    it('accepts oklch, and transparency only for the overlay', async () => {
        await openEditor(holder());

        await type(light('--ring'), colors.oklch);
        expect(
            field(light('--ring'))
                .closest('div')!
                .parentElement!.querySelector<HTMLInputElement>(
                    'input[type="color"]',
                )!.value,
        ).toBe(colors.oklchPicker);
        await type(light('--overlay'), colors.translucent);
        await save();
        expect(submitMock.mock.lastCall![1].overrides.light).toEqual({
            '--border': colors.override,
            '--ring': colors.oklch,
            '--overlay': colors.translucent,
        });

        submitMock.mockClear();
        await type(light('--ring'), colors.translucent);
        await save();
        expect(submitMock).not.toHaveBeenCalled();
    });

    it('opens what hides an invalid colour and leads to it', async () => {
        await openEditor(holder(null));
        await showDark();
        await type(dark('--border'), colors.invalid);
        await act(async () =>
            document
                .querySelector<HTMLElement>(
                    'form [role="radio"][value="light"]',
                )!
                .click(),
        );

        await save();

        expect(submitMock).not.toHaveBeenCalled();
        const input = field(dark('--border'));
        expect(document.activeElement).toBe(input);
        expect(isShown(input)).toBe(true);
        expect(input.getAttribute('aria-invalid')).toBe('true');
    });

    it('leads to what the server refused', async () => {
        await openEditor(holder(null));
        nextSave = { errors: { custom_css: 'Remove url().' } };
        await save();

        expect(document.activeElement).toBe(css());
        expect(isShown(css())).toBe(true);
        expect(css().getAttribute('aria-invalid')).toBe('true');

        nextSave = { errors: { 'overrides.dark.--card': 'No colour.' } };
        await save();
        expect(document.activeElement).toBe(field(dark('--card')));
        expect(isShown(field(dark('--card')))).toBe(true);
    });

    it('asks before it saves unreadable colours, every time', async () => {
        const container = await openEditor(holder(), {
            failures: [
                failure('--foreground'),
                failure('--foreground', 'dark'),
            ],
        });
        expect(advice()).toEqual([]);
        expect(container.textContent).toContain('tokens.foreground on');

        button('editor.save').focus();
        await save();
        expect(submitMock).not.toHaveBeenCalled();
        const question = document.querySelector('[role="dialog"]')!;
        expect(question.querySelectorAll('li')).toHaveLength(2);
        expect(question.querySelector('li')!.textContent).toContain(
            '1.61 (admin.themes.editor.light)',
        );
        // The safe answer has the focus; the button that asked gets it back.
        expect(document.activeElement).toBe(button('advanced.acceptBack'));
        await click('advanced.acceptBack');
        await wait(0);
        expect(submitMock).not.toHaveBeenCalled();
        expect(document.activeElement).toBe(button('editor.save'));

        await save();
        await click('advanced.accept');
        expect(submitMock.mock.lastCall![1].accept_contrast).toBe(true);

        submitMock.mockClear();
        await save();
        expect(submitMock).not.toHaveBeenCalled();
    });

    it('asks after a refusal of the server too', async () => {
        await openEditor(holder());
        nextSave = {
            errors: { contrast: 'Generic sentence.' },
            flash: { contrastFailures: [failure('--foreground')] },
        };
        await save();
        expect(submitMock.mock.lastCall![1]).not.toHaveProperty(
            'accept_contrast',
        );

        nextSave = {};
        await click('advanced.accept');
        expect(submitMock.mock.lastCall![1].accept_contrast).toBe(true);
    });

    it('counts as an unsaved change and returns with a draft', async () => {
        await openEditor(holder());
        expect(beforeVisit).toHaveLength(0);
        await typeCss('main { margin: 2px }');
        expect(beforeVisit).toHaveLength(1);

        await click('editor.seeOnSite');
        expect(postMock.mock.lastCall![1]).toMatchObject({
            overrides: own.overrides,
            custom_css: 'main { margin: 2px }',
        });
        await unmountAll();
        document.body.replaceChildren();

        const container = await openEditor(
            holder(null, {
                draft: {
                    name: 'Bakery',
                    settings: bakery.settings,
                    version: 'v1',
                    advanced: own,
                },
            }),
        );
        expect(css().value).toBe(own.customCss);
        expect(isShown(css())).toBe(true);
        expect(container.textContent).toContain('editor.unsavedTitle');
    });

    it('restores the look without advanced values, after a question and on save', async () => {
        await openEditor(
            holder({
                overrides: modes<Colors>(
                    { '--border': colors.override },
                    { '--card': colors.otherOverride },
                ),
                customCss: own.customCss,
            }),
        );
        // An entry that is no colour goes too, so it cannot block the save.
        await type(light('--ring'), colors.invalid);

        await click('advanced.restore');
        expect(document.querySelector('[role="dialog"]')?.textContent).toBe(
            [
                'admin.themes.advanced.restoreTitle',
                'admin.themes.advanced.restoreDescription',
                'admin.themes.advanced.restoreBack',
                'admin.themes.advanced.restoreConfirm',
            ].join(''),
        );
        await click('advanced.restoreBack');
        expect(css().value).toBe(own.customCss);

        await click('advanced.restore');
        await click('advanced.restoreConfirm');
        await wait(0);
        expect(css().value).toBe('');
        expect(document.activeElement).toBe(css());
        expect(field(light('--border')).value).toBe(colors.calculated);
        expect(submitMock).not.toHaveBeenCalled();
        // Nothing is left to clear.
        expect(button('advanced.restore')).toBeUndefined();

        await wait(200);
        await asked.at(-1)!.answer({});
        await save();
        expect(submitMock.mock.lastCall![1]).toMatchObject({
            settings: bakery.settings,
            overrides: modes({}, {}),
            custom_css: '',
        });
    });

    it('offers to restore only what its holder can clear', async () => {
        await openEditor(holder(null));
        expect(button('advanced.restore')).toBeUndefined();
        await typeCss('main { margin: 0 }');
        expect(button('advanced.restore')).toBeDefined();
        await unmountAll();
        document.body.replaceChildren();
        asked = [];

        // Somebody else may know of such values, but not remove them.
        await openEditor({ theme: { ...bakery, hasReservedSettings: true } });
        expect(button('advanced.restore')).toBeUndefined();
    });

    it('lists the names for selectors below the css', async () => {
        const container = await openEditor(holder());

        for (const slot of CSS_SLOTS) {
            expect(container.textContent).toContain(slot);
        }
        expect(container.textContent).toContain(CSS_EXAMPLE);
        expect(container.textContent).toContain(
            `Missing on photos: ${CSS_SLOTS_MISSING_ON_PHOTO.join(', ')}`,
        );
    });

    it('takes the advanced values of the newer version after a conflict', async () => {
        await openEditor(holder());
        await typeCss('mine');
        nextSave = { errors: { conflict: 'Changed.' } };
        await save();
        await click('editor.conflictReload');

        editorProps = makeEditor(
            holder({
                overrides: modes<Colors>({ '--border': colors.newer }, {}),
                customCss: 'theirs',
            }),
        );
        await act(async () =>
            visitMock.mock.lastCall![1].onSuccess?.({ props: editorProps }),
        );

        expect(css().value).toBe('theirs');
        expect(field(light('--border')).value).toBe(colors.newer);
    });

    it('forgets the kept advanced values once the permission is gone', async () => {
        await openEditor(holder());
        await typeCss('main { margin: 3px }');
        await wait(200);
        const [values, key] = rememberMock.mock.lastCall!;
        await unmountAll();
        document.body.replaceChildren();
        asked = [];
        remembered = { [key]: values };

        const container = await openEditor(
            { theme: { ...bakery, hasReservedSettings: true } },
            { failures: [failure('--foreground')] },
        );

        expect(container.textContent).not.toContain('editor.unsavedTitle');
        expect(container.textContent).toContain('advanced.reservedWeak');
        expect(beforeVisit).toHaveLength(0);
        await save();
        expect(submitMock.mock.lastCall![1]).not.toHaveProperty('custom_css');
    });

    it('survives a history entry from before this part existed', async () => {
        remembered = {
            'theme-form:7': { name: 'Kept', version: 'v1' },
        };
        await openEditor(holder());

        expect(field('name').value).toBe('Kept');
        expect(css().value).toBe(own.customCss);
    });
});

describe('theme with settings of whoever built the site', () => {
    const cssField = () =>
        document.querySelector('textarea[name="custom_css"]');
    const reserved: Partial<Editor> = {
        theme: { ...bakery, hasReservedSettings: true },
        can: { update: true, delete: false, copy: true },
    };

    it('says that they exist and why the theme cannot be deleted', async () => {
        const container = await openEditor(reserved);

        expect(container.textContent).toContain('advanced.reservedNote');
        expect(container.textContent).toContain('advanced.reservedHint');
        expect(container.textContent).not.toContain('advanced.reservedWeak');
        expect(button('editor.delete')).toBeUndefined();
        expect(cssField()).toBeNull();
    });

    it('does not advise another theme on the site as a way to delete it', async () => {
        const container = await openEditor({
            ...reserved,
            theme: { ...bakery, isActive: true, hasReservedSettings: true },
        });

        expect(container.textContent).toContain('editor.activeReserved');
        expect(container.textContent).not.toContain('editor.activeNote');
    });

    it('says who can help while its colours are hard to read', async () => {
        const container = await openEditor(reserved, {
            failures: [failure('--foreground')],
        });
        // About the saved look, which may stay as it is.
        expect(container.textContent).toContain('advanced.reservedWeak');
        expect(container.textContent).not.toContain('advanced.weakKept');
        expect(advice()).toEqual([]);

        // A change of the look has to be readable, and the client may not
        // be able to make it so.
        await type('text', colors.steps[0]);
        await wait(200);
        await asked[1].answer({ failures: [failure('--foreground')] });
        expect(container.textContent).toContain('advanced.reservedWeak');
        expect(advice()).toEqual(['text']);
        await save();
        expect(submitMock).not.toHaveBeenCalled();
    });

    it('says it after a refusal of the server too', async () => {
        const container = await openEditor(reserved);
        nextSave = {
            errors: { contrast: 'Generic sentence.' },
            flash: { contrastFailures: [failure('--foreground')] },
        };

        await save();

        expect(container.textContent).toContain('advanced.reservedWeak');
        expect(advice()).toEqual(['text']);
    });

    it('warns about them before a copy is made', async () => {
        const container = await openEditor({
            ...newCopy,
            source: { ...newCopy.source!, hasReservedSettings: true },
        });

        expect(container.textContent).toContain('advanced.copyReserved');
    });
});

describe('weak contrast accepted earlier', () => {
    it('lets a client rename the theme, but not change its look', async () => {
        const container = await openEditor(
            {},
            { failures: [failure('--foreground')] },
        );
        // The first verdict is about the saved look.
        expect(container.textContent).toContain('advanced.weakKept');
        await type('name', 'Renamed');
        await save();
        expect(submitMock).toHaveBeenCalledOnce();

        submitMock.mockClear();
        await type('text', colors.steps[0]);
        await wait(200);
        await asked[1].answer({ failures: [failure('--foreground')] });
        expect(advice()).toEqual(['text']);
        await save();
        expect(submitMock).not.toHaveBeenCalled();
    });
});

describe('server rendering', () => {
    it('takes over the page of the server on a phone and then the kept values', async () => {
        vi.stubGlobal('matchMedia', () => ({
            matches: false,
            addEventListener: () => {},
            removeEventListener: () => {},
        }));
        editorProps = makeEditor();
        const page = (
            <I18nProvider initialPage={initialPage}>
                <AdminThemesEdit />
            </I18nProvider>
        );
        const container = document.createElement('main');
        container.innerHTML = renderToString(page);
        document.body.append(container);
        expect(field('primary').value).toBe(colors.saved);

        // The browser's Back button after a look at the site.
        remembered = {
            'theme-form:7': {
                name: 'Kept',
                version: 'v1',
                primary: colors.drafted,
                background: '',
                text: '',
                headingFont: 'base',
                bodyFont: 'base',
                radius: 'base',
                effect: 'base',
            },
        };
        const onRecoverableError = vi.fn();
        const consoleError = vi
            .spyOn(console, 'error')
            .mockImplementation(() => {});
        await act(async () => {
            mountedRoots.push(
                hydrateRoot(container, page, { onRecoverableError }),
            );
        });

        expect(onRecoverableError).not.toHaveBeenCalled();
        expect(consoleError).not.toHaveBeenCalled();
        consoleError.mockRestore();
        expect(field('name').value).toBe('Kept');
        expect(field('primary').value).toBe(colors.drafted);
        expect(container.textContent).toContain('editor.unsavedTitle');
        expect(button('editor.preview')).toBeDefined();
    });
});

describe('page layout', () => {
    const description = () =>
        document
            .getElementById(
                document
                    .querySelector('form [role="combobox"][id$="-layout"]')!
                    .getAttribute('aria-describedby')!,
            )!
            .textContent!.replaceAll('admin.themes.editor.', '');

    it('offers the layouts and says where they can be seen', async () => {
        await openEditor();

        expect(choice('layout').value).toBe('base');
        expect(optionsOf('layout')).toEqual([
            'asInBase',
            'layouts.clinic',
            'layouts.editorial',
        ]);
        expect(description()).toBe('layoutHint');
    });

    it('previews, tries and saves the chosen layout', async () => {
        await openEditor();
        await choose('layout', 'editorial');
        await wait(1000);

        expect(asked.at(-1)!.body).toMatchObject({
            settings: { layout: 'editorial' },
        });
        expect(description()).toBe('layoutHint editorialHint');

        await click('editor.seeOnSite');
        expect(postMock.mock.lastCall![1]).toMatchObject({
            settings: { layout: 'editorial' },
        });
        await save();
        expect(submitMock.mock.lastCall![1]).toMatchObject({
            settings: { layout: 'editorial' },
        });
    });

    it('tells which fonts and corners come from the layout', async () => {
        await openEditor();
        const inherited = () =>
            ['headingFont', 'bodyFont', 'radius', 'effect'].map((name) =>
                document
                    .querySelector(`form [role="combobox"][id$="-${name}"]`)!
                    .textContent!.replace('admin.themes.editor.', ''),
            );
        expect(inherited()).toEqual(Array(4).fill('asInBase'));

        await choose('layout', 'clinic');
        expect(inherited()).toEqual([
            'asInBase',
            'asInBase',
            'asInLayout',
            'asInBase',
        ]);

        await choose('layout', 'editorial');
        expect(inherited()).toEqual([
            'asInLayout',
            'asInBase',
            'asInLayout',
            'asInBase',
        ]);
    });

    it('offers the standard layout only in place of another one', async () => {
        const { base } = makeEditor();
        await openEditor({ base: { ...base!, layout: 'editorial' } });
        expect(optionsOf('layout')[1]).toBe('layouts.default');

        await unmountAll();
        document.body.replaceChildren();
        await openEditor({
            theme: {
                ...bakery,
                settings: { ...bakery.settings, layout: 'default' },
            },
        });
        expect(choice('layout').value).toBe('default');
    });
});

describe('other states', () => {
    it('only shows a theme the account may not change', async () => {
        const container = await openEditor({
            can: { update: false, delete: false, copy: false },
        });

        expect(container.textContent).toContain('editor.readOnly');
        expect(field('primary').disabled).toBe(true);
        expect(button('editor.save')).toBeUndefined();
        expect(button('editor.seeOnSite')).toBeUndefined();
        expect(button('editor.resetColor')).toBeUndefined();
        // The saved look comes from a stylesheet; there is nothing to ask.
        expect(asked).toHaveLength(0);
        expect(
            document.querySelector('link[href="/admin/themes/preview.css"]'),
        ).not.toBeNull();
        expect(
            container.querySelector('[data-appearance-preview]'),
        ).not.toBeNull();
    });

    it('explains a theme whose base is gone and lets delete it', async () => {
        const container = await openEditor({
            base: null,
            can: { update: true, delete: true, copy: false },
        });

        expect(
            container.querySelector('[role="alert"]')?.textContent,
        ).toContain('admin.themes.editor.baseGone');
        expect(container.querySelector('form')).toBeNull();
        expect(asked).toHaveLength(0);
        expect(button('editor.delete')).toBeDefined();
    });

    it('moves the sample to a dialog on a narrow screen', async () => {
        vi.stubGlobal('matchMedia', () => ({
            matches: false,
            addEventListener: () => {},
            removeEventListener: () => {},
        }));
        const container = await openEditor();

        expect(document.querySelector('[data-appearance-preview]')).toBeNull();
        const open = button('editor.preview');
        expect(open.parentElement).toBe(button('editor.save').parentElement);

        await act(async () => {
            open.focus();
            open.click();
        });
        const dialog = document.querySelector('[role="dialog"]')!;
        expect(
            dialog.querySelector('[data-appearance-preview]'),
        ).not.toBeNull();
        expect(dialog.contains(button('editor.seeOnSite'))).toBe(true);
        expect(container.contains(dialog)).toBe(false);
    });

    it('visits the fields in the order they are read', async () => {
        const container = await openEditor();
        const names = Array.from(
            container.querySelectorAll<HTMLElement>(
                'form input:not([type="color"]):not([aria-hidden]), form [role="combobox"]',
            ),
        ).map(
            (control) =>
                control.getAttribute('name') ?? control.id.replace(/^.*-/, ''),
        );

        expect(names).toEqual([
            'name',
            'primary',
            'background',
            'text',
            'headingFont',
            'bodyFont',
            'layout',
            'radius',
            'effect',
        ]);
        expect(
            container.querySelector(
                '[tabindex]:not([tabindex="0"]):not([tabindex="-1"])',
            ),
        ).toBeNull();
    });
});
