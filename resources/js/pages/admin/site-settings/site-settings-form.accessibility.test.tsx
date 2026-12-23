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
import AdminSiteSettingsEdit from './edit';

type Errors = Record<string, string>;

const submitMock = vi.fn();
let nextErrors: Errors | null = null;
let editorProps: App.Data.Admin.Settings.SiteSettingsEditorData;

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
            recentlySuccessful: false,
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

    return {
        useForm,
        usePage: () => ({ props: editorProps }),
        router: {
            visit: vi.fn(),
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

function blankTranslation(): App.Data.Admin.Settings.SiteSettingTranslationFormData {
    return {
        tagline: null,
        footerText: null,
        seoTitle: null,
        seoDescription: null,
        autoReplyText: null,
        announcementText: null,
        announcementLinkLabel: null,
        cookieBannerTitle: null,
        cookieBannerDescription: null,
    };
}

function makeEditor(
    settings: Partial<App.Data.Admin.Settings.SiteSettingsFormData> = {},
): App.Data.Admin.Settings.SiteSettingsEditorData {
    return {
        settings: {
            updatedAt: null,
            siteName: 'Starter',
            logoMediaId: null,
            ogImageMediaId: null,
            contactEmail: null,
            contactPhone: null,
            addressLine: null,
            postalCode: null,
            city: null,
            countryCode: null,
            contactRecipientEmail: null,
            socialLinks: {
                facebook: '',
                instagram: '',
                linkedin: '',
                x: '',
                youtube: '',
                tiktok: '',
                github: '',
            },
            translations: { en: blankTranslation(), pl: blankTranslation() },
            theme: null,
            defaultTheme: 'system',
            defaultContentFormat: 'tiptap',
            faviconMediaId: null,
            appIconMediaId: null,
            taxId: null,
            mapUrl: null,
            mapLatitude: null,
            mapLongitude: null,
            openingHours: {
                monday: { opens: '', closes: '' },
                tuesday: { opens: '', closes: '' },
                wednesday: { opens: '', closes: '' },
                thursday: { opens: '', closes: '' },
                friday: { opens: '', closes: '' },
                saturday: { opens: '', closes: '' },
                sunday: { opens: '', closes: '' },
            },
            googleSiteVerification: null,
            plausibleDomain: null,
            ga4Id: null,
            gtmId: null,
            metaPixelId: null,
            chatProvider: null,
            chatWidgetId: null,
            contactRecipients: [],
            contactAutoReply: false,
            showLoginLink: true,
            stickyHeader: false,
            opsAlertEmails: null,
            opsReportEmails: null,
            announcementEnabled: false,
            articleDisplay: {
                reading_time: true,
                toc: true,
                related: true,
                neighbours: true,
                updated_at: true,
                author: true,
            },
            announcementTone: 'info',
            announcementDisplay: 'bar',
            leadReminder: 24,
            announcementLinkUrl: null,
            announcementStartsOn: null,
            announcementEndsOn: null,
            ...settings,
        },
        locales: {
            available: [
                { code: 'en', name: 'English', native: 'English', dir: 'ltr' },
                { code: 'pl', name: 'Polish', native: 'Polski', dir: 'ltr' },
            ],
            default: 'en',
        },
        themes: ['studio', 'ocean'],
        themeNames: { studio: 'Studio', ocean: 'Ocean' },
        themeDescriptions: { studio: 'Cool paper.', ocean: 'Deep sea.' },
        themeEffects: { ocean: 'bubbles' },
        activeTheme: 'studio',
        previewTheme: null,
        canUpdate: true,
        socialNetworks: [
            { network: 'facebook', label: 'Facebook' },
            { network: 'linkedin', label: 'LinkedIn' },
        ],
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

function field(container: HTMLElement, name: string): HTMLInputElement {
    return container.querySelector<HTMLInputElement>(
        `[role="tabpanel"] [name="${name}"]`,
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

/** Selects a tab by value (Radix trigger ids end with `-trigger-{value}`). */
async function selectTab(container: HTMLElement, value: string) {
    await act(async () => {
        container
            .querySelector<HTMLButtonElement>(
                `[role="tab"][id$="-trigger-${value}"]`,
            )
            ?.focus();
    });
}

async function submit(container: HTMLElement) {
    const button = container.querySelector<HTMLButtonElement>(
        '[role="tabpanel"] button[type="submit"]',
    )!;

    await act(async () => {
        button.click();
    });
}

/** Value of the selected tab (Radix trigger ids end with `-trigger-{value}`). */
function activeTab(container: HTMLElement): string | undefined {
    return container
        .querySelector('[role="tab"][aria-selected="true"]')
        ?.id.split('-trigger-')[1];
}

function describedByTexts(element: HTMLElement): (string | null)[] {
    return (element.getAttribute('aria-describedby') ?? '')
        .split(' ')
        .map((id) => document.getElementById(id)?.textContent ?? null);
}

beforeEach(() => {
    nextErrors = null;
});

afterEach(async () => {
    submitMock.mockClear();
    await act(async () => {
        mountedRoots.splice(0).forEach((root) => root.unmount());
    });
    document.body.replaceChildren();
});

describe('SiteSettingsForm', () => {
    it('renders the shared settings in their own tab and only the texts in each language tab', async () => {
        editorProps = makeEditor();
        const container = await render(<AdminSiteSettingsEdit />);

        expect(container.querySelectorAll('[role="tab"]')).toHaveLength(3);
        expect(field(container, 'site_name').value).toBe('Starter');
        expect(field(container, 'social_links.facebook')).not.toBeNull();
        expect(field(container, 'social_links.linkedin')).not.toBeNull();
        expect(
            [...container.querySelectorAll('button')].some(
                (button) =>
                    button.textContent ===
                    'admin.siteSettings.fields.recipientAdd',
            ),
        ).toBe(true);
        expect(
            container.querySelector(
                '[role="switch"][id$="contact_auto_reply"]',
            ),
        ).not.toBeNull();
        expect(field(container, 'seo_title')).toBeNull();

        await selectTab(container, 'en');

        expect(field(container, 'seo_title')).not.toBeNull();
        expect(field(container, 'auto_reply_text')).not.toBeNull();
        expect(field(container, 'site_name')).toBeNull();
        expect(field(container, 'contact_email')).toBeNull();
        expect(field(container, 'social_links.facebook')).toBeNull();
    });

    it('submits empty optional values as null with the version, social links and translations', async () => {
        editorProps = makeEditor({ updatedAt: '2026-09-01T10:00:00+00:00' });
        const container = await render(<AdminSiteSettingsEdit />);

        await type(field(container, 'site_name'), 'Acme');
        await type(
            field(container, 'social_links.linkedin'),
            'https://www.linkedin.com/company/acme',
        );
        await selectTab(container, 'en');
        await type(field(container, 'tagline'), 'We build things');
        await submit(container);

        const [route, payload] = submitMock.mock.lastCall!;
        expect(route.url).toBe('/admin/site-settings');
        expect(route.method).toBe('put');
        expect(payload).toMatchObject({
            updated_at: '2026-09-01T10:00:00+00:00',
            site_name: 'Acme',
            logo_media_id: null,
            og_image_media_id: null,
            contact_email: null,
            contact_recipient_email: null,
            social_links: {
                linkedin: 'https://www.linkedin.com/company/acme',
                facebook: '',
            },
            translations: {
                en: { tagline: 'We build things', seo_title: '' },
                pl: { tagline: '' },
            },
        });
    });

    it('edits the announcement bar: shared switch, tone, link and dates, texts per language', async () => {
        editorProps = makeEditor({
            announcementEnabled: true,
            announcementTone: 'warning',
            announcementDisplay: 'bar',
            leadReminder: 24,
            announcementStartsOn: '2026-12-24',
        });
        const container = await render(<AdminSiteSettingsEdit />);

        expect(
            container.querySelector(
                '[role="switch"][id$="announcement_enabled"]',
            ),
        ).not.toBeNull();
        expect(field(container, 'announcement_starts_on').value).toBe(
            '2026-12-24',
        );
        await type(field(container, 'announcement_link_url'), '/contact');
        expect(field(container, 'announcement_text')).toBeNull();

        await selectTab(container, 'pl');
        await type(field(container, 'announcement_text'), 'Nieczynne 24–26.12');
        await type(field(container, 'announcement_link_label'), 'Godziny');
        await submit(container);

        expect(submitMock.mock.lastCall![1]).toMatchObject({
            announcement_enabled: true,
            announcement_tone: 'warning',
            announcement_display: 'bar',
            lead_reminder_hours: '24',
            default_content_format: 'tiptap',
            show_login_link: true,
            sticky_header: false,
            announcement_link_url: '/contact',
            announcement_starts_on: '2026-12-24',
            announcement_ends_on: null,
            translations: {
                pl: {
                    announcement_text: 'Nieczynne 24–26.12',
                    announcement_link_label: 'Godziny',
                },
                en: { announcement_text: '' },
            },
        });
    });

    it('shows server errors next to the fields they belong to', async () => {
        editorProps = makeEditor();
        nextErrors = {
            contact_email: 'The contact email must be a valid email address.',
            'social_links.facebook': 'The link must start with https://.',
            'translations.en.seo_title':
                'The title may not exceed 70 characters.',
        };
        const container = await render(<AdminSiteSettingsEdit />);

        await submit(container);

        expect(describedByTexts(field(container, 'contact_email'))).toContain(
            'The contact email must be a valid email address.',
        );
        expect(
            describedByTexts(field(container, 'social_links.facebook')),
        ).toContain('The link must start with https://.');
        expect(
            field(container, 'contact_email').getAttribute('aria-invalid'),
        ).toBe('true');
        expect(container.textContent).toContain(
            'admin.siteSettings.errorsInOtherTabs',
        );

        await selectTab(container, 'en');

        expect(describedByTexts(field(container, 'seo_title'))).toContain(
            'The title may not exceed 70 characters.',
        );
    });

    it('switches to the shared tab when only shared settings have errors', async () => {
        editorProps = makeEditor();
        nextErrors = { site_name: 'The site name is required.' };
        const container = await render(<AdminSiteSettingsEdit />);

        await selectTab(container, 'pl');
        await submit(container);

        expect(activeTab(container)).toBe('shared');
        expect(describedByTexts(field(container, 'site_name'))).toContain(
            'The site name is required.',
        );
    });

    it('switches to the language whose texts have errors', async () => {
        editorProps = makeEditor();
        nextErrors = {
            'translations.pl.seo_description': 'Too long.',
        };
        const container = await render(<AdminSiteSettingsEdit />);

        await submit(container);

        expect(activeTab(container)).toBe('pl');
        const description = container.querySelector<HTMLTextAreaElement>(
            '[role="tabpanel"] textarea[name="seo_description"]',
        )!;
        expect(describedByTexts(description)).toContain('Too long.');
    });

    it('links to the System page for the site-wide noindex switch', async () => {
        editorProps = makeEditor({});
        const container = await render(<AdminSiteSettingsEdit />);

        const link = Array.from(container.querySelectorAll('a')).find(
            (anchor) =>
                anchor.textContent ===
                'admin.siteSettings.searchVisibility.link',
        );
        expect(link?.getAttribute('href')).toBe('/admin/system');
    });

    it('chooses a theme for the form and saves it with the form', async () => {
        editorProps = makeEditor({});
        const container = await render(<AdminSiteSettingsEdit />);

        // One miniature of each theme.
        expect(
            container.querySelectorAll('[data-appearance-preview][inert]'),
        ).toHaveLength(2);
        expect(container.textContent).toContain('admin.themes.index.onSite');

        await act(async () => {
            container
                .querySelector<HTMLInputElement>(
                    'input[type="radio"][value="ocean"]',
                )!
                .click();
        });

        // Chosen but not saved: visitors still see the current one.
        expect(container.textContent).toContain('admin.themes.unsaved');
        expect(container.textContent).toContain('admin.themes.index.onSite');

        await submit(container);

        expect(submitMock.mock.lastCall![1]).toMatchObject({
            theme: 'ocean',
        });
    });

    it('names a theme made in the panel', async () => {
        const editor = makeEditor({});
        editorProps = {
            ...editor,
            themes: [...editor.themes, 'custom-a1b2c3d4'],
            themeNames: { ...editor.themeNames, 'custom-a1b2c3d4': 'Bakery' },
            activeTheme: 'custom-a1b2c3d4',
            previewTheme: 'custom-a1b2c3d4',
        };
        const container = await render(<AdminSiteSettingsEdit />);

        expect(
            container.querySelector<HTMLInputElement>(
                'input[type="radio"][value="custom-a1b2c3d4"]',
            ),
        ).toMatchObject({ checked: true });
        expect(container.textContent).toContain('Bakery');
        expect(container.textContent).not.toContain('admin.themes.custom');
        expect(container.textContent).not.toContain('undefined');
    });

    it('shows the working theme when the saved one is broken, without changing it', async () => {
        editorProps = makeEditor({ theme: 'custom-a1b2c3d4' });
        const container = await render(<AdminSiteSettingsEdit />);

        expect(
            container.querySelector<HTMLInputElement>(
                'input[type="radio"][value="studio"]',
            ),
        ).toMatchObject({ checked: true });

        await submit(container);

        expect(submitMock.mock.lastCall![1]).toMatchObject({
            theme: 'custom-a1b2c3d4',
        });
    });

    it('says that the saved theme is broken and lets choose the one visitors see', async () => {
        editorProps = makeEditor({ theme: 'custom-a1b2c3d4' });
        const container = await render(<AdminSiteSettingsEdit />);
        const button = (label: string) =>
            Array.from(container.querySelectorAll('button')).find(
                (node) => node.textContent === label,
            );

        expect(container.textContent).toContain('admin.themes.picker.broken');
        expect(button('admin.themes.save')).toBeUndefined();

        await act(async () =>
            button('admin.themes.picker.chooseFallback')!.click(),
        );

        // Chosen, but the settings still hold the broken one.
        expect(container.textContent).toContain('admin.themes.unsaved');
        expect(button('admin.themes.picker.chooseFallback')).toBeUndefined();

        await act(async () => button('admin.themes.save')!.click());

        expect(submitMock.mock.lastCall![1]).toMatchObject({
            theme: 'studio',
        });
    });

    it('leads to the themes', async () => {
        editorProps = makeEditor({});
        const container = await render(<AdminSiteSettingsEdit />);

        expect(container.textContent).not.toContain(
            'admin.themes.picker.broken',
        );
        expect(
            Array.from(container.querySelectorAll('a')).find(
                (link) => link.textContent === 'admin.themes.picker.editThemes',
            )?.pathname,
        ).toBe('/admin/themes');
    });

    it('shows an account that only views the values, without saving or previewing', async () => {
        editorProps = {
            ...makeEditor({
                contactRecipients: ['owner@example.test'],
                theme: 'custom-a1b2c3d4',
            }),
            previewTheme: 'ocean',
            canUpdate: false,
        };
        const container = await render(<AdminSiteSettingsEdit />);

        expect(field(container, 'site_name').value).toBe('Starter');
        expect(
            Array.from(
                container.querySelectorAll<HTMLInputElement>(
                    'input, textarea, button[role="combobox"], button[role="switch"]',
                ),
            )
                .filter(
                    (control) =>
                        control.type !== 'hidden' &&
                        !control.matches(':disabled') &&
                        !control.closest('fieldset:disabled'),
                )
                // The light and dark miniatures are only a way to look.
                .filter((control) => !control.name.endsWith('-mode')),
        ).toEqual([]);

        const labels = Array.from(container.querySelectorAll('button')).map(
            (button) => button.textContent,
        );

        expect(
            Array.from(
                container.querySelectorAll<HTMLButtonElement>(
                    '[role="tabpanel"] button:not(:disabled):not([aria-expanded])',
                ),
            ).map((button) => button.textContent),
        ).toEqual([]);

        // Nothing to cancel either.
        expect(container.textContent).not.toContain(
            'admin.siteSettings.cancel',
        );

        for (const label of [
            'admin.siteSettings.save',
            'admin.themes.preview',
            'admin.themes.save',
            'admin.themes.endPreview',
            'admin.themes.picker.chooseFallback',
        ]) {
            expect(labels).not.toContain(label);
        }
    });
});
