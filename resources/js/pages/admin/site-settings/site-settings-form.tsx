import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import {
    Alert,
    ConflictDialog,
    Link,
    PageHeader,
    ResourceForm,
    Stack,
    Tabs,
    type ImagePickerFieldLabels,
    type ResourceFormRepeaterItem,
    type ResourceFormSection,
} from '@/design-system/primitives';
import { useMediaImagePicker } from '@/hooks/use-media-image-picker';
import { useUnsavedChangesGuard } from '@/hooks/use-unsaved-changes-guard';
import { useTranslation } from '@/i18n';
import { index as adminIndex } from '@/routes/admin';
import { index as systemIndex } from '@/routes/admin/system';
import {
    edit as siteSettingsEdit,
    update as siteSettingsUpdate,
} from '@/routes/admin/site-settings';
import { ThemePicker } from './theme-picker';

type EditorData = App.Data.Admin.Settings.SiteSettingsEditorData;
type SocialNetwork = App.Enums.SocialNetwork;
type Weekday = App.Enums.Weekday;

const WEEKDAYS: Weekday[] = [
    'monday',
    'tuesday',
    'wednesday',
    'thursday',
    'friday',
    'saturday',
    'sunday',
];

const THEMES: App.Enums.ThemePreference[] = ['system', 'light', 'dark'];
const ANNOUNCEMENT_TONES: App.Enums.AnnouncementTone[] = ['info', 'warning'];
const ANNOUNCEMENT_DISPLAYS: App.Enums.AnnouncementDisplay[] = ['bar', 'popup'];

/** Request keys of the settings shared by every language. */
const SHARED_FIELDS = [
    'site_name',
    'logo_media_id',
    'og_image_media_id',
    'contact_email',
    'contact_phone',
    'address_line',
    'postal_code',
    'city',
    'country_code',
    'contact_recipient_email',
    'theme',
    'default_theme',
    'favicon_media_id',
    'app_icon_media_id',
    'tax_id',
    'map_url',
    'map_latitude',
    'map_longitude',
    'google_site_verification',
    'plausible_domain',
    'ga4_id',
    'gtm_id',
    'meta_pixel_id',
    'chat_provider',
    'chat_widget_id',
    'announcement_tone',
    'announcement_display',
    'lead_reminder_hours',
    'default_content_format',
    'ops_alert_emails',
    'ops_report_emails',
    'announcement_link_url',
    'announcement_starts_on',
    'announcement_ends_on',
] as const;

/** Request keys of the texts of one language (`translations.{locale}.*`). */
const TRANSLATION_FIELDS = [
    'tagline',
    'footer_text',
    'seo_title',
    'seo_description',
    'auto_reply_text',
    'announcement_text',
    'announcement_link_label',
    'cookie_banner_title',
    'cookie_banner_description',
] as const;

type SharedField = (typeof SHARED_FIELDS)[number];
type TranslationField = (typeof TRANSLATION_FIELDS)[number];
type TranslationState = Record<TranslationField, string>;

type OpeningHoursState = Record<Weekday, { opens: string; closes: string }>;

type SiteSettingsFormState = Record<SharedField, string> & {
    social_links: Record<SocialNetwork, string>;
    translations: Record<string, TranslationState>;
    opening_hours: OpeningHoursState;
    contact_recipients: ResourceFormRepeaterItem[];
    contact_auto_reply: boolean;
    announcement_enabled: boolean;
    show_login_link: boolean;
    sticky_header: boolean;
} & Record<ArticleSwitch, boolean>;

/** Switches of the public article page, sent as `article_display`. */
const ARTICLE_SWITCHES = [
    'article_reading_time',
    'article_toc',
    'article_related',
    'article_neighbours',
    'article_updated_at',
    'article_author',
] as const;
type ArticleSwitch = (typeof ARTICLE_SWITCHES)[number];

function isArticleSwitch(name: string): name is ArticleSwitch {
    return (ARTICLE_SWITCHES as readonly string[]).includes(name);
}

/** Contact form recipients the settings accept (UpdateSiteSettingsRequest). */
const MAX_RECIPIENTS = 5;

/**
 * Values of one language tab: the shared settings, one `social_links.{network}`
 * entry per network and the texts of the tab's language.
 */
type TextKey =
    | SharedField
    | TranslationField
    | `social_links.${SocialNetwork}`
    | `opening_hours.${Weekday}.${'opens' | 'closes'}`;

type TabValues = Record<TextKey, string> &
    Record<ArticleSwitch, boolean> & {
        contact_recipients: ResourceFormRepeaterItem[];
        contact_auto_reply: boolean;
        announcement_enabled: boolean;
        show_login_link: boolean;
        sticky_header: boolean;
    };

function socialField(network: SocialNetwork): `social_links.${SocialNetwork}` {
    return `social_links.${network}`;
}

function hoursField(
    day: Weekday,
    edge: 'opens' | 'closes',
): `opening_hours.${Weekday}.${'opens' | 'closes'}` {
    return `opening_hours.${day}.${edge}`;
}

/** Value of the tab with the settings shared by every language. */
const SHARED_TAB = 'shared';

function translationPrefix(locale: string): string {
    return `translations.${locale}.`;
}

function toTranslationState(
    translation:
        | App.Data.Admin.Settings.SiteSettingTranslationFormData
        | undefined,
): TranslationState {
    return {
        tagline: translation?.tagline ?? '',
        footer_text: translation?.footerText ?? '',
        seo_title: translation?.seoTitle ?? '',
        seo_description: translation?.seoDescription ?? '',
        auto_reply_text: translation?.autoReplyText ?? '',
        announcement_text: translation?.announcementText ?? '',
        announcement_link_label: translation?.announcementLinkLabel ?? '',
        cookie_banner_title: translation?.cookieBannerTitle ?? '',
        cookie_banner_description: translation?.cookieBannerDescription ?? '',
    };
}

function nullable(value: string): string | null {
    return value.trim() === '' ? null : value;
}

export type SiteSettingsFormProps = {
    editor: EditorData;
};

/**
 * Site settings screen: a first tab with the settings shared by every
 * language (brand, appearance, contact, social links, sharing image, contact
 * form recipients), then one tab per active public locale with only the texts
 * of that language. Each tab is a `ResourceForm`; submitting any tab saves
 * everything. A stale version opens the conflict dialog. An account that only
 * views gets the values without saving.
 */
export function SiteSettingsForm({ editor }: SiteSettingsFormProps) {
    const { settings, locales, socialNetworks } = editor;
    const { t } = useTranslation();

    const form = useForm<SiteSettingsFormState>({
        site_name: settings.siteName,
        logo_media_id:
            settings.logoMediaId === null ? '' : String(settings.logoMediaId),
        og_image_media_id:
            settings.ogImageMediaId === null
                ? ''
                : String(settings.ogImageMediaId),
        contact_email: settings.contactEmail ?? '',
        contact_phone: settings.contactPhone ?? '',
        address_line: settings.addressLine ?? '',
        postal_code: settings.postalCode ?? '',
        city: settings.city ?? '',
        country_code: settings.countryCode ?? '',
        contact_recipient_email: settings.contactRecipientEmail ?? '',
        theme: settings.theme ?? '',
        default_theme: settings.defaultTheme,
        favicon_media_id:
            settings.faviconMediaId === null
                ? ''
                : String(settings.faviconMediaId),
        app_icon_media_id:
            settings.appIconMediaId === null
                ? ''
                : String(settings.appIconMediaId),
        tax_id: settings.taxId ?? '',
        map_url: settings.mapUrl ?? '',
        map_latitude:
            settings.mapLatitude === null ? '' : String(settings.mapLatitude),
        map_longitude:
            settings.mapLongitude === null ? '' : String(settings.mapLongitude),
        google_site_verification: settings.googleSiteVerification ?? '',
        plausible_domain: settings.plausibleDomain ?? '',
        ops_alert_emails: settings.opsAlertEmails ?? '',
        ops_report_emails: settings.opsReportEmails ?? '',
        ga4_id: settings.ga4Id ?? '',
        gtm_id: settings.gtmId ?? '',
        meta_pixel_id: settings.metaPixelId ?? '',
        chat_provider: settings.chatProvider ?? '',
        chat_widget_id: settings.chatWidgetId ?? '',
        opening_hours: { ...settings.openingHours },
        contact_recipients: settings.contactRecipients.map((email) => ({
            email,
        })),
        contact_auto_reply: settings.contactAutoReply,
        show_login_link: settings.showLoginLink,
        sticky_header: settings.stickyHeader,
        announcement_enabled: settings.announcementEnabled,
        announcement_tone: settings.announcementTone,
        announcement_display: settings.announcementDisplay,
        lead_reminder_hours: String(settings.leadReminder),
        default_content_format: settings.defaultContentFormat,
        announcement_link_url: settings.announcementLinkUrl ?? '',
        announcement_starts_on: settings.announcementStartsOn ?? '',
        announcement_ends_on: settings.announcementEndsOn ?? '',
        article_reading_time: settings.articleDisplay.reading_time,
        article_toc: settings.articleDisplay.toc,
        article_related: settings.articleDisplay.related,
        article_neighbours: settings.articleDisplay.neighbours,
        article_updated_at: settings.articleDisplay.updated_at,
        article_author: settings.articleDisplay.author,
        social_links: { ...settings.socialLinks },
        translations: Object.fromEntries(
            locales.available.map((locale) => [
                locale.code,
                toTranslationState(settings.translations[locale.code]),
            ]),
        ),
    });

    const [activeTab, setActiveTab] = useState(SHARED_TAB);
    const [isConflictOpen, setIsConflictOpen] = useState(false);

    const errors = form.errors as Partial<Record<string, string>>;
    const errorKeys = Object.keys(errors).filter((key) => errors[key]);

    const inlineKeys = new Set<string>([
        ...SHARED_FIELDS,
        ...socialNetworks.map((option) => socialField(option.network)),
        ...WEEKDAYS.flatMap((day) => [
            hoursField(day, 'opens'),
            hoursField(day, 'closes'),
        ]),
        ...locales.available.flatMap((locale) =>
            TRANSLATION_FIELDS.map(
                (field) => `${translationPrefix(locale.code)}${field}`,
            ),
        ),
        'contact_recipients',
        'contact_auto_reply',
        'announcement_enabled',
        'show_login_link',
        'sticky_header',
        ...form.data.contact_recipients.map(
            (_, position) => `contact_recipients.${position}`,
        ),
    ]);

    /** Errors that no field renders inline (e.g. `updated_at`, `translations`). */
    const generalErrors = errorKeys
        .filter((key) => key !== 'conflict' && !inlineKeys.has(key))
        .map((key) => errors[key] as string);

    const localeHasErrors = (code: string, keys: string[] = errorKeys) =>
        keys.some((key) => key.startsWith(translationPrefix(code)));

    const sharedHasErrors = (keys: string[] = errorKeys) =>
        keys.some(
            (key) => inlineKeys.has(key) && !key.startsWith('translations.'),
        );

    const tabHasErrors = (tab: string, keys: string[] = errorKeys) =>
        tab === SHARED_TAB ? sharedHasErrors(keys) : localeHasErrors(tab, keys);

    const tabs = [
        SHARED_TAB,
        ...locales.available.map((locale) => locale.code),
    ];

    useUnsavedChangesGuard(
        form.isDirty,
        t('admin.siteSettings.unsavedChanges'),
    );

    function handleChange(
        code: string,
        name: string,
        value: TabValues[keyof TabValues],
    ) {
        if (name === 'contact_recipients' && Array.isArray(value)) {
            form.setData('contact_recipients', value);

            return;
        }

        if (name === 'contact_auto_reply' && typeof value === 'boolean') {
            form.setData('contact_auto_reply', value);

            return;
        }

        if (name === 'announcement_enabled' && typeof value === 'boolean') {
            form.setData('announcement_enabled', value);

            return;
        }

        if (name === 'show_login_link' && typeof value === 'boolean') {
            form.setData('show_login_link', value);

            return;
        }

        if (name === 'sticky_header' && typeof value === 'boolean') {
            form.setData('sticky_header', value);

            return;
        }

        if (isArticleSwitch(name) && typeof value === 'boolean') {
            form.setData(name, value);

            return;
        }

        if (typeof value !== 'string') {
            return;
        }

        if (name.startsWith('opening_hours.')) {
            const [, day, edge] = name.split('.') as [
                string,
                Weekday,
                'opens' | 'closes',
            ];

            form.setData('opening_hours', {
                ...form.data.opening_hours,
                [day]: { ...form.data.opening_hours[day], [edge]: value },
            });

            return;
        }

        if (name.startsWith('social_links.')) {
            const network = name.slice('social_links.'.length) as SocialNetwork;

            form.setData('social_links', {
                ...form.data.social_links,
                [network]: value,
            });

            return;
        }

        if ((TRANSLATION_FIELDS as readonly string[]).includes(name)) {
            form.setData('translations', {
                ...form.data.translations,
                [code]: {
                    ...form.data.translations[code],
                    [name]: value,
                },
            });

            return;
        }

        form.setData(name as SharedField, value);
    }

    function submit() {
        form.transform((data) => ({
            updated_at: settings.updatedAt,
            article_display: {
                reading_time: data.article_reading_time,
                toc: data.article_toc,
                related: data.article_related,
                neighbours: data.article_neighbours,
                updated_at: data.article_updated_at,
                author: data.article_author,
            },
            site_name: data.site_name,
            logo_media_id:
                data.logo_media_id === '' ? null : Number(data.logo_media_id),
            og_image_media_id:
                data.og_image_media_id === ''
                    ? null
                    : Number(data.og_image_media_id),
            contact_email: nullable(data.contact_email),
            contact_phone: nullable(data.contact_phone),
            address_line: nullable(data.address_line),
            postal_code: nullable(data.postal_code),
            city: nullable(data.city),
            country_code: nullable(data.country_code),
            contact_recipient_email: nullable(data.contact_recipient_email),
            contact_recipients: data.contact_recipients
                .map((item) => (item.email ?? '').trim())
                .filter((email) => email !== ''),
            contact_auto_reply: data.contact_auto_reply,
            show_login_link: data.show_login_link,
            sticky_header: data.sticky_header,
            theme: nullable(data.theme),
            default_theme: data.default_theme,
            favicon_media_id:
                data.favicon_media_id === ''
                    ? null
                    : Number(data.favicon_media_id),
            app_icon_media_id:
                data.app_icon_media_id === ''
                    ? null
                    : Number(data.app_icon_media_id),
            tax_id: nullable(data.tax_id),
            map_url: nullable(data.map_url),
            map_latitude: nullable(data.map_latitude),
            map_longitude: nullable(data.map_longitude),
            google_site_verification: nullable(data.google_site_verification),
            plausible_domain: nullable(data.plausible_domain),
            ops_alert_emails: nullable(data.ops_alert_emails),
            ops_report_emails: nullable(data.ops_report_emails),
            announcement_enabled: data.announcement_enabled,
            announcement_tone: data.announcement_tone,
            announcement_display: data.announcement_display,
            lead_reminder_hours: data.lead_reminder_hours,
            default_content_format: data.default_content_format,
            announcement_link_url: nullable(data.announcement_link_url),
            announcement_starts_on: nullable(data.announcement_starts_on),
            announcement_ends_on: nullable(data.announcement_ends_on),
            opening_hours: data.opening_hours,
            social_links: data.social_links,
            translations: data.translations,
        }));

        form.submit(siteSettingsUpdate(), {
            preserveScroll: true,
            onSuccess: () => form.setDefaults(),
            onError: (received: Partial<Record<string, string>>) => {
                if (received.conflict) {
                    setIsConflictOpen(true);

                    return;
                }

                const keys = Object.keys(received);

                if (tabHasErrors(activeTab, keys)) {
                    return;
                }

                const target = tabs.find((tab) => tabHasErrors(tab, keys));

                if (target) {
                    setActiveTab(target);
                }
            },
        });
    }

    function reloadLatest() {
        setIsConflictOpen(false);
        router.visit(siteSettingsEdit.url(), { preserveState: false });
    }

    const imagePicker = useMediaImagePicker();
    const imageLabels: ImagePickerFieldLabels = {
        choose: t('admin.siteSettings.image.choose'),
        change: t('admin.siteSettings.image.change'),
        remove: t('admin.siteSettings.image.remove'),
        empty: t('admin.siteSettings.image.empty'),
        preview: t('admin.siteSettings.image.preview'),
    };
    const picker = {
        ...imagePicker,
        labels: {
            ...imagePicker.labels,
            dialogTitle: t('admin.siteSettings.image.choose'),
            submit: t('admin.siteSettings.image.choose'),
        },
    };

    function localeState(code: string): string {
        if (localeHasErrors(code)) {
            return t('admin.siteSettings.localeHasErrors');
        }

        const translation = form.data.translations[code];

        return TRANSLATION_FIELDS.some((field) => translation[field].trim())
            ? t('admin.siteSettings.localeTranslated')
            : t('admin.siteSettings.localeMissing');
    }

    function sharedState(): string {
        return sharedHasErrors()
            ? t('admin.siteSettings.localeHasErrors')
            : t('admin.siteSettings.sharedTabState');
    }

    function tabName(tab: string): string {
        return tab === SHARED_TAB
            ? t('admin.siteSettings.sharedTab')
            : (locales.available.find((locale) => locale.code === tab)
                  ?.native ?? tab);
    }

    const otherTabsWithErrors = tabs
        .filter((tab) => tab !== activeTab && tabHasErrors(tab))
        .map(tabName);

    function sharedSections(): ResourceFormSection<TabValues>[] {
        return [
            {
                id: 'general',
                title: t('admin.siteSettings.sections.general.title'),
                description: t(
                    'admin.siteSettings.sections.general.description',
                ),
                fields: [
                    {
                        type: 'text',
                        name: 'site_name',
                        label: t('admin.siteSettings.fields.siteName'),
                        hint: t('admin.siteSettings.fields.siteNameHelp'),
                        required: true,
                        autoComplete: 'organization',
                    },
                    {
                        type: 'image',
                        name: 'logo_media_id',
                        label: t('admin.siteSettings.fields.logo'),
                        hint: t('admin.siteSettings.fields.logoHelp'),
                        picker,
                        labels: imageLabels,
                    },
                ],
            },
            {
                id: 'appearance',
                collapsible: true,
                title: t('admin.siteSettings.sections.appearance.title'),
                description: t(
                    'admin.siteSettings.sections.appearance.description',
                ),
                fields: [
                    {
                        type: 'select',
                        name: 'default_theme',
                        label: t('admin.siteSettings.fields.defaultTheme'),
                        hint: t('admin.siteSettings.fields.defaultThemeHelp'),
                        required: true,
                        options: THEMES.map((theme) => ({
                            value: theme,
                            label: t(`admin.siteSettings.themes.${theme}`),
                        })),
                    },
                    {
                        type: 'switch',
                        name: 'show_login_link',
                        label: t('admin.siteSettings.fields.showLoginLink'),
                        hint: t('admin.siteSettings.fields.showLoginLinkHelp'),
                    },
                    {
                        type: 'switch',
                        name: 'sticky_header',
                        label: t('admin.siteSettings.fields.stickyHeader'),
                        hint: t('admin.siteSettings.fields.stickyHeaderHelp'),
                    },
                    {
                        type: 'image',
                        name: 'favicon_media_id',
                        label: t('admin.siteSettings.fields.favicon'),
                        hint: t('admin.siteSettings.fields.faviconHelp'),
                        picker,
                        labels: imageLabels,
                    },
                    {
                        type: 'image',
                        name: 'app_icon_media_id',
                        label: t('admin.siteSettings.fields.appIcon'),
                        hint: t('admin.siteSettings.fields.appIconHelp'),
                        picker,
                        labels: imageLabels,
                    },
                ],
            },
            {
                id: 'contact',
                collapsible: true,
                title: t('admin.siteSettings.sections.contact.title'),
                description: t(
                    'admin.siteSettings.sections.contact.description',
                ),
                fields: [
                    {
                        type: 'text',
                        name: 'contact_email',
                        inputType: 'email',
                        autoComplete: 'email',
                        label: t('admin.siteSettings.fields.contactEmail'),
                    },
                    {
                        type: 'text',
                        name: 'contact_phone',
                        inputType: 'tel',
                        autoComplete: 'tel',
                        label: t('admin.siteSettings.fields.contactPhone'),
                        hint: t('admin.siteSettings.fields.contactPhoneHelp'),
                    },
                    {
                        type: 'text',
                        name: 'address_line',
                        autoComplete: 'address-line1',
                        label: t('admin.siteSettings.fields.addressLine'),
                    },
                    {
                        type: 'text',
                        name: 'postal_code',
                        autoComplete: 'postal-code',
                        label: t('admin.siteSettings.fields.postalCode'),
                    },
                    {
                        type: 'text',
                        name: 'city',
                        autoComplete: 'address-level2',
                        label: t('admin.siteSettings.fields.city'),
                    },
                    {
                        type: 'text',
                        name: 'country_code',
                        autoComplete: 'country',
                        label: t('admin.siteSettings.fields.countryCode'),
                        hint: t('admin.siteSettings.fields.countryCodeHelp'),
                    },
                    {
                        type: 'text',
                        name: 'tax_id',
                        label: t('admin.siteSettings.fields.taxId'),
                        hint: t('admin.siteSettings.fields.taxIdHelp'),
                    },
                    {
                        type: 'text',
                        name: 'map_url',
                        inputType: 'url',
                        label: t('admin.siteSettings.fields.mapUrl'),
                        hint: t('admin.siteSettings.fields.mapUrlHelp'),
                        placeholder: 'https://',
                    },
                    {
                        type: 'text',
                        name: 'map_latitude',
                        label: t('admin.siteSettings.fields.mapLatitude'),
                        hint: t('admin.siteSettings.fields.mapCoordinatesHelp'),
                        placeholder: '52.229676',
                    },
                    {
                        type: 'text',
                        name: 'map_longitude',
                        label: t('admin.siteSettings.fields.mapLongitude'),
                        placeholder: '21.012229',
                    },
                ],
            },
            {
                id: 'hours',
                collapsible: true,
                title: t('admin.siteSettings.sections.hours.title'),
                description: t('admin.siteSettings.sections.hours.description'),
                fields: WEEKDAYS.flatMap((day) => [
                    {
                        type: 'text' as const,
                        name: hoursField(day, 'opens'),
                        label: t('admin.siteSettings.fields.opens', {
                            day: t(`weekdays.${day}`),
                        }),
                        placeholder: '09:00',
                    },
                    {
                        type: 'text' as const,
                        name: hoursField(day, 'closes'),
                        label: t('admin.siteSettings.fields.closes', {
                            day: t(`weekdays.${day}`),
                        }),
                        placeholder: '17:00',
                    },
                ]),
            },
            {
                id: 'social',
                collapsible: true,
                title: t('admin.siteSettings.sections.social.title'),
                description: t(
                    'admin.siteSettings.sections.social.description',
                ),
                fields: socialNetworks.map((option) => ({
                    type: 'text' as const,
                    name: socialField(option.network),
                    inputType: 'url' as const,
                    label: t('admin.siteSettings.fields.socialUrl', {
                        network: option.label,
                    }),
                    hint: t('admin.siteSettings.fields.socialUrlHelp'),
                    placeholder: 'https://',
                })),
            },
            {
                id: 'seo',
                collapsible: true,
                title: t('admin.siteSettings.sections.seo.title'),
                description: t('admin.siteSettings.sections.seo.description'),
                fields: [
                    {
                        type: 'image',
                        name: 'og_image_media_id',
                        label: t('admin.siteSettings.fields.ogImage'),
                        hint: t('admin.siteSettings.fields.ogImageHelp'),
                        picker,
                        labels: imageLabels,
                    },
                    {
                        type: 'text',
                        name: 'google_site_verification',
                        label: t(
                            'admin.siteSettings.fields.googleVerification',
                        ),
                        hint: t(
                            'admin.siteSettings.fields.googleVerificationHelp',
                        ),
                    },
                    {
                        type: 'text',
                        name: 'plausible_domain',
                        label: t('admin.siteSettings.fields.plausibleDomain'),
                        hint: t(
                            'admin.siteSettings.fields.plausibleDomainHelp',
                        ),
                        placeholder: 'example.com',
                    },
                    {
                        type: 'text',
                        name: 'ga4_id',
                        label: t('admin.siteSettings.fields.ga4Id'),
                        hint: t('admin.siteSettings.fields.ga4IdHelp'),
                        placeholder: 'G-XXXXXXXXXX',
                    },
                    {
                        type: 'text',
                        name: 'gtm_id',
                        label: t('admin.siteSettings.fields.gtmId'),
                        hint: t('admin.siteSettings.fields.gtmIdHelp'),
                        placeholder: 'GTM-XXXXXXX',
                    },
                    {
                        type: 'text',
                        name: 'meta_pixel_id',
                        label: t('admin.siteSettings.fields.metaPixelId'),
                        hint: t('admin.siteSettings.fields.metaPixelIdHelp'),
                        placeholder: '123456789012345',
                    },
                    {
                        type: 'select',
                        name: 'chat_provider',
                        label: t('admin.siteSettings.fields.chatProvider'),
                        hint: t('admin.siteSettings.fields.chatProviderHelp'),
                        options: [
                            {
                                value: '',
                                label: t(
                                    'admin.siteSettings.fields.chatProviderNone',
                                ),
                            },
                            {
                                value: 'crisp',
                                label: t(
                                    'admin.siteSettings.fields.chatProviderCrisp',
                                ),
                            },
                            {
                                value: 'tawk',
                                label: t(
                                    'admin.siteSettings.fields.chatProviderTawk',
                                ),
                            },
                        ],
                    },
                    {
                        type: 'text',
                        name: 'chat_widget_id',
                        label: t('admin.siteSettings.fields.chatWidgetId'),
                        hint: t('admin.siteSettings.fields.chatWidgetIdHelp'),
                    },
                ],
            },
            {
                id: 'notifications',
                collapsible: true,
                title: t('admin.siteSettings.sections.notifications.title'),
                description: t(
                    'admin.siteSettings.sections.notifications.description',
                ),
                fields: [
                    {
                        type: 'repeater',
                        name: 'contact_recipients',
                        label: t('admin.siteSettings.fields.recipients'),
                        hint: t('admin.siteSettings.fields.recipientsHelp'),
                        maxItems: MAX_RECIPIENTS,
                        newItem: () => ({ email: '' }),
                        labels: {
                            add: t('admin.siteSettings.fields.recipientAdd'),
                            item: (position) =>
                                t('admin.siteSettings.fields.recipientItem', {
                                    position,
                                }),
                        },
                        itemFields: [
                            {
                                type: 'text',
                                name: 'email',
                                label: t('admin.siteSettings.fields.recipient'),
                                required: true,
                            },
                        ],
                    },
                    {
                        type: 'switch',
                        name: 'contact_auto_reply',
                        label: t('admin.siteSettings.fields.autoReply'),
                        hint: t('admin.siteSettings.fields.autoReplyHelp'),
                    },
                    {
                        type: 'select',
                        name: 'lead_reminder_hours',
                        label: t('admin.siteSettings.fields.leadReminder'),
                        hint: t('admin.siteSettings.fields.leadReminderHelp'),
                        options: (['0', '24', '48', '72'] as const).map(
                            (hours) => ({
                                value: hours,
                                label: t(
                                    `admin.siteSettings.leadReminderDelays.${hours}`,
                                ),
                            }),
                        ),
                    },
                    {
                        type: 'text',
                        name: 'ops_alert_emails',
                        label: t('admin.siteSettings.fields.opsAlertEmails'),
                        hint: t('admin.siteSettings.fields.opsAlertEmailsHelp'),
                        placeholder: 'ops@example.com, owner@example.com',
                    },
                    {
                        type: 'text',
                        name: 'ops_report_emails',
                        label: t('admin.siteSettings.fields.opsReportEmails'),
                        hint: t(
                            'admin.siteSettings.fields.opsReportEmailsHelp',
                        ),
                        placeholder: 'owner@example.com',
                    },
                ],
            },
            {
                id: 'article',
                collapsible: true,
                title: t('admin.siteSettings.sections.article.title'),
                description: t(
                    'admin.siteSettings.sections.article.description',
                ),
                fields: [
                    {
                        type: 'select',
                        name: 'default_content_format',
                        label: t(
                            'admin.siteSettings.fields.defaultContentFormat',
                        ),
                        hint: t(
                            'admin.siteSettings.fields.defaultContentFormatHelp',
                        ),
                        options: (['tiptap', 'markdown'] as const).map(
                            (format) => ({
                                value: format,
                                label: t(`admin.contentFormat.${format}`),
                            }),
                        ),
                    },
                    {
                        type: 'switch',
                        name: 'article_reading_time',
                        label: t(
                            'admin.siteSettings.fields.articleReadingTime',
                        ),
                    },
                    {
                        type: 'switch',
                        name: 'article_toc',
                        label: t('admin.siteSettings.fields.articleToc'),
                        hint: t('admin.siteSettings.fields.articleTocHelp'),
                    },
                    {
                        type: 'switch',
                        name: 'article_related',
                        label: t('admin.siteSettings.fields.articleRelated'),
                        hint: t('admin.siteSettings.fields.articleRelatedHelp'),
                    },
                    {
                        type: 'switch',
                        name: 'article_neighbours',
                        label: t('admin.siteSettings.fields.articleNeighbours'),
                    },
                    {
                        type: 'switch',
                        name: 'article_updated_at',
                        label: t('admin.siteSettings.fields.articleUpdatedAt'),
                        hint: t(
                            'admin.siteSettings.fields.articleUpdatedAtHelp',
                        ),
                    },
                    {
                        type: 'switch',
                        name: 'article_author',
                        label: t('admin.siteSettings.fields.articleAuthor'),
                        hint: t('admin.siteSettings.fields.articleAuthorHelp'),
                    },
                ],
            },
            {
                id: 'announcement',
                collapsible: true,
                title: t('admin.siteSettings.sections.announcement.title'),
                description: t(
                    'admin.siteSettings.sections.announcement.description',
                ),
                fields: [
                    {
                        type: 'switch',
                        name: 'announcement_enabled',
                        label: t(
                            'admin.siteSettings.fields.announcementEnabled',
                        ),
                        hint: t(
                            'admin.siteSettings.fields.announcementEnabledHelp',
                        ),
                    },
                    {
                        type: 'select',
                        name: 'announcement_tone',
                        label: t('admin.siteSettings.fields.announcementTone'),
                        hint: t(
                            'admin.siteSettings.fields.announcementToneHelp',
                        ),
                        required: true,
                        options: ANNOUNCEMENT_TONES.map((tone) => ({
                            value: tone,
                            label: t(
                                `admin.siteSettings.announcementTones.${tone}`,
                            ),
                        })),
                    },
                    {
                        type: 'select',
                        name: 'announcement_display',
                        label: t(
                            'admin.siteSettings.fields.announcementDisplay',
                        ),
                        hint: t(
                            'admin.siteSettings.fields.announcementDisplayHelp',
                        ),
                        required: true,
                        options: ANNOUNCEMENT_DISPLAYS.map((display) => ({
                            value: display,
                            label: t(
                                `admin.siteSettings.announcementDisplays.${display}`,
                            ),
                        })),
                    },
                    {
                        type: 'text',
                        name: 'announcement_link_url',
                        label: t(
                            'admin.siteSettings.fields.announcementLinkUrl',
                        ),
                        hint: t(
                            'admin.siteSettings.fields.announcementLinkUrlHelp',
                        ),
                    },
                    {
                        type: 'date',
                        name: 'announcement_starts_on',
                        label: t(
                            'admin.siteSettings.fields.announcementStartsOn',
                        ),
                        hint: t(
                            'admin.siteSettings.fields.announcementStartsOnHelp',
                        ),
                    },
                    {
                        type: 'date',
                        name: 'announcement_ends_on',
                        label: t(
                            'admin.siteSettings.fields.announcementEndsOn',
                        ),
                        hint: t(
                            'admin.siteSettings.fields.announcementEndsOnHelp',
                        ),
                    },
                ],
            },
        ];
    }

    function textSections(
        locale: App.Data.Content.ContentLocaleData,
        values: TabValues,
    ): ResourceFormSection<TabValues>[] {
        return [
            {
                id: `texts-${locale.code}`,
                collapsible: true,
                title: t('admin.siteSettings.sections.texts.title', {
                    language: locale.native,
                }),
                description: t('admin.siteSettings.sections.texts.description'),
                fields: [
                    {
                        type: 'text',
                        name: 'tagline',
                        label: t('admin.siteSettings.fields.tagline'),
                        hint: t('admin.siteSettings.fields.taglineHelp'),
                    },
                    {
                        type: 'textarea',
                        name: 'footer_text',
                        rows: 2,
                        label: t('admin.siteSettings.fields.footerText'),
                        hint: t('admin.siteSettings.fields.footerTextHelp'),
                    },
                    {
                        type: 'text',
                        name: 'seo_title',
                        label: t('admin.siteSettings.fields.seoTitle'),
                        hint: t('admin.siteSettings.fields.seoTitleCounter', {
                            length: String(values.seo_title).length,
                        }),
                    },
                    {
                        type: 'textarea',
                        name: 'seo_description',
                        rows: 3,
                        label: t('admin.siteSettings.fields.seoDescription'),
                        hint: t(
                            'admin.siteSettings.fields.seoDescriptionCounter',
                            { length: String(values.seo_description).length },
                        ),
                    },
                    {
                        type: 'textarea',
                        name: 'auto_reply_text',
                        rows: 4,
                        label: t('admin.siteSettings.fields.autoReplyText'),
                        hint: t('admin.siteSettings.fields.autoReplyTextHelp'),
                    },
                    {
                        type: 'text',
                        name: 'announcement_text',
                        label: t('admin.siteSettings.fields.announcementText'),
                        hint: t(
                            'admin.siteSettings.fields.announcementTextCounter',
                            { length: String(values.announcement_text).length },
                        ),
                    },
                    {
                        type: 'text',
                        name: 'announcement_link_label',
                        label: t(
                            'admin.siteSettings.fields.announcementLinkLabel',
                        ),
                        hint: t(
                            'admin.siteSettings.fields.announcementLinkLabelHelp',
                        ),
                    },
                    {
                        type: 'text',
                        name: 'cookie_banner_title',
                        label: t('admin.siteSettings.fields.cookieBannerTitle'),
                        hint: t(
                            'admin.siteSettings.fields.cookieBannerTitleHelp',
                        ),
                    },
                    {
                        type: 'textarea',
                        name: 'cookie_banner_description',
                        rows: 3,
                        label: t(
                            'admin.siteSettings.fields.cookieBannerDescription',
                        ),
                        hint: t(
                            'admin.siteSettings.fields.cookieBannerDescriptionHelp',
                        ),
                    },
                ],
            },
        ];
    }

    return (
        <Stack gap="relaxed">
            <PageHeader
                density="compact"
                title={t('admin.siteSettings.title')}
                description={t('admin.siteSettings.description')}
            />

            {generalErrors.length > 0 && (
                <Alert
                    tone="danger"
                    title={t('admin.siteSettings.errorSummaryTitle')}
                    description={generalErrors.join(' ')}
                />
            )}

            {otherTabsWithErrors.length > 0 && (
                <Alert
                    tone="danger"
                    title={t('admin.siteSettings.errorsInOtherTabs', {
                        tabs: otherTabsWithErrors.join(', '),
                    })}
                />
            )}

            <ThemePicker
                themes={editor.themes}
                names={editor.themeNames}
                descriptions={editor.themeDescriptions}
                effects={editor.themeEffects}
                value={form.data.theme}
                activeTheme={editor.activeTheme}
                savedTheme={editor.settings.theme}
                previewTheme={editor.previewTheme}
                readOnly={!editor.canUpdate}
                disabled={form.processing}
                onSelect={(theme) => form.setData('theme', theme)}
                onSave={submit}
            />

            <Alert
                tone="neutral"
                title={t('admin.siteSettings.searchVisibility.title')}
                description={
                    <>
                        {t('admin.siteSettings.searchVisibility.description')}{' '}
                        <Link href={systemIndex()}>
                            {t('admin.siteSettings.searchVisibility.link')}
                        </Link>
                    </>
                }
            />

            <Tabs
                ariaLabel={t('admin.siteSettings.languagesLabel')}
                value={activeTab}
                onValueChange={setActiveTab}
                items={tabs.map((code) => {
                    const locale = locales.available.find(
                        (available) => available.code === code,
                    );
                    const prefix = translationPrefix(code);
                    const values: TabValues = {
                        ...Object.fromEntries(
                            SHARED_FIELDS.map((field) => [
                                field,
                                form.data[field],
                            ]),
                        ),
                        ...Object.fromEntries(
                            socialNetworks.map((option) => [
                                socialField(option.network),
                                form.data.social_links[option.network] ?? '',
                            ]),
                        ),
                        ...Object.fromEntries(
                            WEEKDAYS.flatMap((day) => [
                                [
                                    hoursField(day, 'opens'),
                                    form.data.opening_hours[day].opens,
                                ],
                                [
                                    hoursField(day, 'closes'),
                                    form.data.opening_hours[day].closes,
                                ],
                            ]),
                        ),
                        ...(locale
                            ? form.data.translations[code]
                            : toTranslationState(undefined)),
                        contact_recipients: form.data.contact_recipients,
                        contact_auto_reply: form.data.contact_auto_reply,
                        show_login_link: form.data.show_login_link,
                        sticky_header: form.data.sticky_header,
                        announcement_enabled: form.data.announcement_enabled,
                        ...Object.fromEntries(
                            ARTICLE_SWITCHES.map((name) => [
                                name,
                                form.data[name],
                            ]),
                        ),
                    } as TabValues;

                    return {
                        value: code,
                        label: t('admin.siteSettings.localeTabLabel', {
                            language: tabName(code),
                            state: locale ? localeState(code) : sharedState(),
                        }),
                        content: (
                            <ResourceForm<TabValues>
                                stickyActions
                                readOnly={!editor.canUpdate}
                                values={values}
                                errors={{
                                    ...errors,
                                    // The request validates plain addresses;
                                    // the repeater reads `<name>.<index>.email`.
                                    ...Object.fromEntries(
                                        form.data.contact_recipients.map(
                                            (_, position) => [
                                                `contact_recipients.${position}.email`,
                                                errors[
                                                    `contact_recipients.${position}`
                                                ],
                                            ],
                                        ),
                                    ),
                                    ...Object.fromEntries(
                                        TRANSLATION_FIELDS.map((field) => [
                                            field,
                                            errors[`${prefix}${field}`],
                                        ]),
                                    ),
                                }}
                                onChange={(name, value) =>
                                    handleChange(code, name, value)
                                }
                                onSubmit={submit}
                                isPending={form.processing}
                                recentlySuccessful={form.recentlySuccessful}
                                cancelHref={
                                    editor.canUpdate ? adminIndex() : undefined
                                }
                                labels={{
                                    submit: form.processing
                                        ? t('admin.siteSettings.saving')
                                        : t('admin.siteSettings.save'),
                                    cancel: t('admin.siteSettings.cancel'),
                                    errorSummaryTitle: t(
                                        'admin.siteSettings.errorSummaryTitle',
                                    ),
                                    saved: t('admin.siteSettings.updated'),
                                }}
                                sections={
                                    locale
                                        ? textSections(locale, values)
                                        : sharedSections()
                                }
                            />
                        ),
                    };
                })}
            />

            <ConflictDialog
                open={isConflictOpen}
                onOpenChange={setIsConflictOpen}
                title={t('admin.siteSettings.conflictTitle')}
                description={t('admin.siteSettings.conflictDescription')}
                reloadLabel={t('admin.siteSettings.conflictReload')}
                onReload={reloadLatest}
                overwriteLabel={t('admin.siteSettings.cancel')}
                onOverwrite={() => setIsConflictOpen(false)}
            />
        </Stack>
    );
}
