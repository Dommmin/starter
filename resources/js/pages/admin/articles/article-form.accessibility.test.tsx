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
import AdminArticlesCreate from './create';
import AdminArticlesEdit from './edit';

type Errors = Record<string, string>;

const submitMock = vi.fn();
const httpPostMock = vi.fn();
const visitMock = vi.fn();
let nextErrors: Errors | null = null;
let editorProps: App.Data.Admin.Articles.ArticleEditorData;

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');

    function useForm<Data extends object>(initial: Data) {
        const [data, setDataState] = React.useState(initial);
        const [errors, setErrors] = React.useState<Errors>({});
        const transformRef = React.useRef<(value: Data) => unknown>(
            (value) => value,
        );

        return {
            data,
            errors,
            processing: false,
            isDirty: false,
            setData: (
                key: keyof Data | ((current: Data) => Data),
                value?: unknown,
            ) =>
                setDataState((current) =>
                    typeof key === 'function'
                        ? key(current)
                        : { ...current, [key]: value },
                ),
            transform: (callback: (value: Data) => unknown) => {
                transformRef.current = callback;
            },
            setDefaults: () => {},
            submit: (
                route: { url: string; method: string },
                options: {
                    onError?: (errors: Errors) => void;
                    onSuccess?: () => void;
                },
            ) => {
                submitMock(route, transformRef.current(data));

                if (nextErrors) {
                    setErrors(nextErrors);
                    options.onError?.(nextErrors);
                } else {
                    options.onSuccess?.();
                }
            },
        };
    }

    function useHttp() {
        const transformRef = React.useRef<() => unknown>(() => ({}));

        return {
            transform: (callback: () => unknown) => {
                transformRef.current = callback;
            },
            post: (url: string) => httpPostMock(url, transformRef.current()),
        };
    }

    return {
        useForm,
        useHttp,
        usePage: () => ({
            props: {
                ...editorProps,
                seo: {
                    siteName: 'Starter',
                    canonical: 'https://example.test/admin',
                    defaultImage: null,
                    noindex: false,
                },
            },
        }),
        router: {
            visit: (...args: unknown[]) => visitMock(...args),
            delete: vi.fn(),
            on: () => () => {},
        },
        Head: ({ children }: { children?: ReactNode }) => <>{children}</>,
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
    };
});

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

const locales: App.Data.Content.ContentLocalesData = {
    available: [
        { code: 'en', name: 'English', native: 'English', dir: 'ltr' },
        { code: 'de', name: 'German', native: 'Deutsch', dir: 'ltr' },
    ],
    default: 'en',
};

function blankTranslation(): App.Data.Admin.Articles.ArticleTranslationFormData {
    return {
        title: '',
        slug: '',
        excerpt: null,
        metaDescription: null,
        body: null,
        bodyMarkdown: null,
        status: 'draft',
        publishedOn: null,
        seoTitle: null,
        focusKeyword: null,
        noindex: false,
        ogImageMediaId: null,
    };
}

function makeEditor(
    can: Partial<App.Data.Admin.Articles.ArticleAbilitiesData> = {},
    article: Partial<App.Data.Admin.Articles.ArticleFormData> = {},
): App.Data.Admin.Articles.ArticleEditorData {
    return {
        article: {
            id: null,
            updatedAt: null,
            coverMediaId: null,
            translations: { en: blankTranslation(), de: blankTranslation() },
            tagIds: [],
            commentsEnabled: true,
            seriesId: null,
            seriesPart: null,
            ...article,
        },
        locales,
        can: {
            create: true,
            update: true,
            publish: true,
            delete: false,
            suggestSeo: false,
            suggestTranslation: false,
            rewriteText: false,
            duplicate: false,
            publishLocked: false,
            ...can,
        },
        previewUrls: {},
        tagOptions: [],
        seriesOptions: [],
        maxTags: 10,
        trashDays: 30,
        defaultContentFormat: 'markdown',
    };
}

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

const mountedRoots: Root[] = [];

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

function input(container: HTMLElement, name: string): HTMLInputElement {
    return container.querySelector<HTMLInputElement>(
        `[role="tabpanel"] input[name="${name}"]`,
    )!;
}

async function type(element: HTMLInputElement, value: string) {
    await act(async () => {
        Object.getOwnPropertyDescriptor(
            window.HTMLInputElement.prototype,
            'value',
        )!.set!.call(element, value);
        element.dispatchEvent(new Event('input', { bubbles: true }));
    });
}

async function typeIntoTextarea(element: HTMLTextAreaElement, value: string) {
    await act(async () => {
        Object.getOwnPropertyDescriptor(
            window.HTMLTextAreaElement.prototype,
            'value',
        )!.set!.call(element, value);
        element.dispatchEvent(new Event('input', { bubbles: true }));
    });
}

/** Waits for the lazily loaded markdown guard and editor to settle. */
async function waitFor(condition: () => boolean): Promise<void> {
    for (let attempt = 0; attempt < 100; attempt++) {
        if (condition()) {
            return;
        }

        await act(async () => {
            await new Promise((resolve) => setTimeout(resolve, 10));
        });
    }

    throw new Error('The form did not reach the expected state.');
}

async function submit(container: HTMLElement) {
    const button = container.querySelector<HTMLButtonElement>(
        '[role="tabpanel"] button[type="submit"]',
    )!;

    await act(async () => {
        button.click();
    });
}

beforeEach(() => {
    nextErrors = null;
});

afterEach(async () => {
    submitMock.mockClear();
    httpPostMock.mockReset();
    visitMock.mockClear();
    await act(async () => {
        mountedRoots.splice(0).forEach((root) => root.unmount());
    });
    document.body.replaceChildren();
});

describe('ArticleForm', () => {
    it('submits excerpt, publication day and a null cover for a new article', async () => {
        editorProps = makeEditor();
        const container = await render(<AdminArticlesCreate />);

        await type(input(container, 'title'), 'Company news');
        await type(input(container, 'published_on'), '2026-10-01');
        const excerpt = container.querySelector<HTMLTextAreaElement>(
            '[role="tabpanel"] textarea[name="excerpt"]',
        )!;
        await act(async () => {
            Object.getOwnPropertyDescriptor(
                window.HTMLTextAreaElement.prototype,
                'value',
            )!.set!.call(excerpt, 'Monthly summary');
            excerpt.dispatchEvent(new Event('input', { bubbles: true }));
        });
        await submit(container);

        const [route, payload] = submitMock.mock.lastCall!;
        expect(route.url).toBe('/admin/articles');
        expect(payload).toMatchObject({
            cover_media_id: null,
            translations: {
                en: {
                    title: 'Company news',
                    slug: 'company-news',
                    excerpt: 'Monthly summary',
                    published_on: '2026-10-01',
                    body: null,
                    body_markdown: null,
                },
            },
        });
        expect(payload).not.toHaveProperty('updated_at');
    });

    it('edits a markdown body and submits it without a rich text body', async () => {
        editorProps = makeEditor(
            {},
            {
                id: 9,
                updatedAt: '2026-09-01T10:00:00+00:00',
                translations: {
                    en: {
                        ...blankTranslation(),
                        title: 'Spring',
                        slug: 'spring',
                        bodyMarkdown: '| a | b |\n| --- | --- |\n| 1 | 2 |',
                    },
                    de: blankTranslation(),
                },
            },
        );
        const container = await render(<AdminArticlesEdit />);

        // A table is outside the visual schema, so the body stays in the
        // source mode of the markdown field.
        await waitFor(
            () =>
                container.querySelector<HTMLTextAreaElement>(
                    '[role="tabpanel"] textarea[name="body_markdown"]',
                ) !== null,
        );
        expect(
            container.querySelector(
                '[role="tabpanel"] [contenteditable="true"]',
            ),
        ).toBeNull();

        const body = container.querySelector<HTMLTextAreaElement>(
            '[role="tabpanel"] textarea[name="body_markdown"]',
        )!;
        await typeIntoTextarea(body, '## Wiosna\n\nTekst.');
        await submit(container);

        const payload = submitMock.mock.lastCall![1];
        expect(payload.translations.en).toMatchObject({
            body: null,
            body_markdown: '## Wiosna\n\nTekst.',
        });
        expect(payload.translations.de).toMatchObject({
            body: null,
            body_markdown: null,
        });
    });

    it('keeps the rich text field for a saved Tiptap body', async () => {
        const document = {
            type: 'doc',
            content: [
                {
                    type: 'paragraph',
                    content: [{ type: 'text', text: 'Hello' }],
                },
            ],
        };
        editorProps = makeEditor(
            {},
            {
                id: 9,
                updatedAt: '2026-09-01T10:00:00+00:00',
                translations: {
                    en: {
                        ...blankTranslation(),
                        title: 'Spring',
                        slug: 'spring',
                        body: document,
                    },
                    de: blankTranslation(),
                },
            },
        );
        const container = await render(<AdminArticlesEdit />);
        await waitFor(
            () =>
                container.querySelector(
                    '[role="tabpanel"] [contenteditable="true"]',
                ) !== null,
        );

        expect(
            container.querySelector(
                '[role="tabpanel"] textarea[name="body_markdown"]',
            ),
        ).toBeNull();
        expect(
            container.querySelector(
                '[role="tabpanel"] input[type="hidden"][name="body_markdown"]',
            ),
        ).toBeNull();

        await submit(container);

        expect(submitMock.mock.lastCall![1].translations.en).toMatchObject({
            body: document,
            body_markdown: null,
        });
    });

    it('keeps the shared cover and sends the version on update', async () => {
        editorProps = makeEditor(
            {},
            {
                id: 9,
                updatedAt: '2026-09-01T10:00:00+00:00',
                coverMediaId: 12,
                translations: {
                    en: {
                        ...blankTranslation(),
                        title: 'Spring',
                        slug: 'spring',
                    },
                    de: blankTranslation(),
                },
            },
        );
        const container = await render(<AdminArticlesEdit />);

        const preview = container.querySelector<HTMLImageElement>(
            '[role="tabpanel"] img',
        );
        expect(preview?.getAttribute('src')).toContain(
            '/admin/media/12/preview',
        );
        expect(input(container, 'cover_media_id').value).toBe('12');

        await submit(container);

        const [route, payload] = submitMock.mock.lastCall!;
        expect(route.url).toBe('/admin/articles/9');
        expect(payload).toMatchObject({
            cover_media_id: 12,
            updated_at: '2026-09-01T10:00:00+00:00',
        });
    });

    it('keeps SEO on its own tab and opens it when saving fails there', async () => {
        editorProps = makeEditor();
        nextErrors = { 'translations.en.seo_title': 'Too long.' };
        const container = await render(<AdminArticlesCreate />);
        const panelOf = (name: string) =>
            input(container, name).closest<HTMLElement>('[role="tabpanel"]')!;

        expect(panelOf('title').hidden).toBe(false);
        expect(panelOf('seo_title').hidden).toBe(true);

        await type(input(container, 'title'), 'Company news');
        await submit(container);

        expect(panelOf('seo_title').hidden).toBe(false);
        expect(panelOf('title').hidden).toBe(true);
        expect(document.activeElement).toBe(input(container, 'seo_title'));
    });

    it('shows a cover error inline instead of the general summary', async () => {
        editorProps = makeEditor();
        nextErrors = { cover_media_id: 'Choose a clean image.' };
        const container = await render(<AdminArticlesCreate />);

        await type(input(container, 'title'), 'Company news');
        await submit(container);

        // The mode switch of the markdown field is a group as well; the
        // cover field is the group the error is described by.
        const group = container.querySelector<HTMLElement>(
            '[role="tabpanel"] [role="group"][aria-describedby]',
        )!;
        const describedBy = group.getAttribute('aria-describedby')!;
        expect(
            describedBy
                .split(' ')
                .map((id) => document.getElementById(id)?.textContent),
        ).toContain('Choose a clean image.');
        expect(
            Array.from(container.querySelectorAll('[role="alert"]')).filter(
                (alert) =>
                    alert.textContent === 'Choose a clean image.' &&
                    !group.contains(alert),
            ),
        ).toHaveLength(0);
    });
    it('sends the default excerpt for translation and fills the excerpt of the tab', async () => {
        httpPostMock.mockResolvedValue({
            title: 'Firmennachrichten',
            excerpt: 'Monatliche Zusammenfassung',
            metaDescription: '',
            body: null,
        });
        editorProps = makeEditor(
            { suggestTranslation: true },
            {
                translations: {
                    en: {
                        ...blankTranslation(),
                        title: 'Company news',
                        excerpt: 'Monthly summary',
                    },
                    de: blankTranslation(),
                },
            },
        );
        const container = await render(<AdminArticlesCreate />);
        await act(async () => {
            container
                .querySelector<HTMLButtonElement>(
                    '[role="tab"][id$="-trigger-de"]',
                )
                ?.focus();
        });
        const translate = Array.from(
            container.querySelectorAll<HTMLButtonElement>(
                '[role="tabpanel"] button',
            ),
        ).find(
            (button) =>
                button.textContent?.trim() ===
                'admin.assistant.translation.action',
        )!;

        await act(async () => {
            translate.click();
        });

        expect(httpPostMock).toHaveBeenCalledWith(
            '/admin/assistant/translation',
            expect.objectContaining({
                subject: 'article',
                target_locale: 'de',
                title: 'Company news',
                excerpt: 'Monthly summary',
            }),
        );
        expect(input(container, 'title').value).toBe('Firmennachrichten');
        expect(
            container.querySelector<HTMLTextAreaElement>(
                '[role="tabpanel"] textarea[name="excerpt"]',
            )?.value,
        ).toBe('Monatliche Zusammenfassung');
    });
});
