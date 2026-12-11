import type { FormDataConvertible } from '@inertiajs/core';
import { router, useForm } from '@inertiajs/react';
import { ExternalLink } from 'lucide-react';
import { useState } from 'react';
import {
    Alert,
    Button,
    ConfirmDialog,
    ConflictDialog,
    PageHeader,
    ResourceForm,
    SelectField,
    Stack,
    Tabs,
    Text,
    type MarkdownFieldLabels,
    type RichTextDocument,
    type RichTextFieldLabels,
} from '@/design-system/primitives';
import { TranslationAssist } from '@/components/admin/translation-assist';
import { useContentLinkPicker } from '@/hooks/use-content-link-picker';
import { useMediaImagePicker } from '@/hooks/use-media-image-picker';
import { useSeoMetaAssist } from '@/hooks/use-seo-meta-assist';
import { useTextRewriteAssist } from '@/hooks/use-text-rewrite-assist';
import {
    useTranslationAssist,
    type TranslationDraft,
} from '@/hooks/use-translation-assist';
import { useUnsavedChangesGuard } from '@/hooks/use-unsaved-changes-guard';
import { useTranslation } from '@/i18n';
import { SeoInsights } from '@/components/admin/seo-section';
import { richTextBlockLabels } from '@/lib/rich-text-block-labels';
import { contentFormatField, savedContentFormat } from '@/lib/content-format';
import { documentText, firstParagraph, markdownText } from '@/lib/seo-analysis';
import { fieldAssists } from '@/lib/field-assists';
import { slugify } from '@/lib/slug';
import {
    destroy as pagesDestroy,
    duplicate as pagesDuplicate,
    edit as pagesEdit,
    index as pagesIndex,
    store as pagesStore,
    update as pagesUpdate,
} from '@/routes/admin/pages';
import { index as pageSectionsIndex } from '@/routes/admin/pages/sections';

type EditorData = App.Data.Admin.Pages.PageEditorData;
type TranslationFormData = App.Data.Admin.Pages.PageTranslationFormData;

/** Local, editable state of one language version (snake_case = request keys). */
type TranslationValues = {
    title: string;
    slug: string;
    meta_description: string;
    seo_title: string;
    focus_keyword: string;
    noindex: boolean;
    og_image_media_id: string;
    body: RichTextDocument;
    body_markdown: string;
    /** Chosen editor; not sent, the filled body field says the format. */
    content_format: App.Enums.ContentFormat;
    status: App.Enums.PublicationStatus;
};

/**
 * Request-ready form state. The rich text body is kept serialised because
 * Inertia form data must be JSON-convertible, while Tiptap node attributes
 * are open (`unknown`).
 */
type TranslationState = Omit<TranslationValues, 'body'> & { body: string };

type PageFormState = {
    layout_mode: 'rich_text' | 'sections';
    translations: Record<string, TranslationState>;
};

/** Mirrors the `meta_description` rule of the request (`max:320`). */
const META_DESCRIPTION_MAX = 320;

const TRANSLATION_FIELDS = [
    'title',
    'slug',
    'meta_description',
    'seo_title',
    'focus_keyword',
    'noindex',
    'og_image_media_id',
    'body',
    'body_markdown',
    'status',
] as const;

const EMPTY_DOCUMENT: RichTextDocument = { type: 'doc', content: [] };

function parseDocument(serialized: string): RichTextDocument {
    const parsed: unknown = JSON.parse(serialized);

    return typeof parsed === 'object' &&
        parsed !== null &&
        'type' in parsed &&
        parsed.type === 'doc'
        ? (parsed as RichTextDocument)
        : EMPTY_DOCUMENT;
}

/** A document with nothing but empty paragraphs is stored as "no body". */
function isEmptyDocument(document: RichTextDocument): boolean {
    return (document.content ?? []).every(
        (node) =>
            node.type === 'paragraph' && (node.content ?? []).length === 0,
    );
}

function usesMarkdown(values: {
    content_format: App.Enums.ContentFormat;
}): boolean {
    return values.content_format === 'markdown';
}

function hasBody(state: TranslationState): boolean {
    return usesMarkdown(state)
        ? state.body_markdown.trim() !== ''
        : !isEmptyDocument(parseDocument(state.body));
}

function toState(
    translation: TranslationFormData | undefined,
    defaultFormat: App.Enums.ContentFormat,
): TranslationState {
    return {
        title: translation?.title ?? '',
        slug: translation?.slug ?? '',
        meta_description: translation?.metaDescription ?? '',
        seo_title: translation?.seoTitle ?? '',
        focus_keyword: translation?.focusKeyword ?? '',
        noindex: translation?.noindex ?? false,
        og_image_media_id: translation?.ogImageMediaId
            ? String(translation.ogImageMediaId)
            : '',
        body: JSON.stringify(translation?.body ?? EMPTY_DOCUMENT),
        body_markdown: translation?.bodyMarkdown ?? '',
        content_format: savedContentFormat(translation) ?? defaultFormat,
        status: translation?.status ?? 'draft',
    };
}

function plainText(
    values: { body: RichTextDocument; body_markdown: string },
    markdown: boolean,
): string {
    return markdown
        ? markdownText(values.body_markdown)
        : documentText(values.body);
}

function errorPrefix(locale: string): string {
    return `translations.${locale}.`;
}

export type PageFormProps = {
    editor: EditorData;
};

/**
 * Shared create/edit screen of a content page: one tab per active public
 * locale (each a `ResourceForm` submitting all languages at once), auto-slug,
 * optimistic-lock conflict handling and deletion.
 */
export function PageForm({ editor }: PageFormProps) {
    const { page, locales, can } = editor;
    const pageId = page.id;
    const { t } = useTranslation();

    const form = useForm<PageFormState>({
        layout_mode: page.layoutMode === 'sections' ? 'sections' : 'rich_text',
        translations: Object.fromEntries(
            locales.available.map((locale) => [
                locale.code,
                toState(
                    page.translations[locale.code],
                    editor.defaultContentFormat,
                ),
            ]),
        ),
    });

    const [activeLocale, setActiveLocale] = useState(locales.default);
    const previewUrl: string | undefined = editor.previewUrls[activeLocale];
    const activeLanguage =
        locales.available.find((locale) => locale.code === activeLocale)
            ?.native ?? activeLocale;
    const [manualSlugs, setManualSlugs] = useState<Record<string, boolean>>(
        () =>
            Object.fromEntries(
                locales.available.map((locale) => [
                    locale.code,
                    (page.translations[locale.code]?.slug ?? '') !== '',
                ]),
            ),
    );
    const [isConflictOpen, setIsConflictOpen] = useState(false);
    const [isDeleteOpen, setIsDeleteOpen] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);
    const [isDuplicating, setIsDuplicating] = useState(false);

    const errors = form.errors as Partial<Record<string, string>>;
    const errorKeys = Object.keys(errors).filter((key) => errors[key]);

    const localeHasErrors = (code: string) =>
        errorKeys.some((key) => key.startsWith(errorPrefix(code)));

    const firstLocaleWithErrors = (keys: string[]) =>
        locales.available.find((locale) =>
            keys.some((key) => key.startsWith(errorPrefix(locale.code))),
        )?.code;

    /** Errors that no field renders inline (e.g. `updated_at`, `translations.de`). */
    const generalErrors = errorKeys
        .filter(
            (key) =>
                key !== 'conflict' &&
                !locales.available.some((locale) =>
                    TRANSLATION_FIELDS.some(
                        (field) =>
                            key === `${errorPrefix(locale.code)}${field}`,
                    ),
                ),
        )
        .map((key) => errors[key] as string);

    useUnsavedChangesGuard(form.isDirty, t('admin.pages.unsavedChanges'));

    function updateTranslation(
        code: string,
        changes: Partial<TranslationState>,
    ) {
        form.setData('translations', {
            ...form.data.translations,
            [code]: { ...form.data.translations[code], ...changes },
        });
    }

    function handleChange<Key extends keyof TranslationValues>(
        code: string,
        name: Key,
        value: TranslationValues[Key],
    ) {
        if (name === 'title' && !manualSlugs[code]) {
            updateTranslation(code, {
                title: value as string,
                slug: slugify(value as string),
            });

            return;
        }

        if (name === 'slug') {
            setManualSlugs((current) => ({
                ...current,
                [code]: value !== '',
            }));
        }

        updateTranslation(
            code,
            name === 'body'
                ? { body: JSON.stringify(value) }
                : { [name]: value },
        );
    }

    function submit() {
        form.transform((data) => ({
            translations: Object.fromEntries(
                Object.entries(data.translations).map(([code, translation]) => {
                    const { content_format: format, ...state } = translation;

                    if (format === 'markdown') {
                        return [
                            code,
                            {
                                ...state,
                                og_image_media_id:
                                    state.og_image_media_id || null,
                                body: null,
                                body_markdown:
                                    state.body_markdown.trim() === ''
                                        ? null
                                        : state.body_markdown,
                            },
                        ];
                    }

                    const body: FormDataConvertible = JSON.parse(state.body);

                    return [
                        code,
                        {
                            ...state,
                            og_image_media_id: state.og_image_media_id || null,
                            body: isEmptyDocument(parseDocument(state.body))
                                ? null
                                : body,
                            body_markdown: null,
                        },
                    ];
                }),
            ),
            ...(pageId !== null ? { updated_at: page.updatedAt ?? '' } : {}),
        }));

        const options = {
            preserveScroll: true,
            onSuccess: () => form.setDefaults(),
            onError: (received: Partial<Record<string, string>>) => {
                if (received.conflict) {
                    setIsConflictOpen(true);

                    return;
                }

                const keys = Object.keys(received);
                const target = localeHasErrorsIn(keys, activeLocale)
                    ? activeLocale
                    : firstLocaleWithErrors(keys);

                if (target) {
                    setActiveLocale(target);
                }
            },
        };

        if (pageId === null) {
            form.submit(pagesStore(), options);
        } else {
            form.submit(pagesUpdate(pageId), options);
        }
    }

    function reloadLatest() {
        if (pageId === null) {
            return;
        }

        setIsConflictOpen(false);
        router.visit(pagesEdit.url(pageId), { preserveState: false });
    }

    /** Copies the saved page; unsaved edits are not part of the copy. */
    function duplicateRecord() {
        if (pageId === null) {
            return;
        }

        if (form.isDirty && !window.confirm(t('admin.pages.unsavedChanges'))) {
            return;
        }

        setIsDuplicating(true);
        router.post(pagesDuplicate.url(pageId), undefined, {
            onFinish: () => setIsDuplicating(false),
        });
    }

    function confirmDelete() {
        if (pageId === null) {
            return;
        }

        setIsDeleting(true);
        router.delete(pagesDestroy.url(pageId), {
            onFinish: () => setIsDeleting(false),
        });
    }

    const imagePicker = useMediaImagePicker();
    const contentLinkPicker = useContentLinkPicker();
    const seoMetaAssist = useSeoMetaAssist({
        enabled: can.suggestSeo && can.update,
        subject: 'page',
    });
    const textRewriteAssist = useTextRewriteAssist({
        enabled: can.rewriteText && can.update,
        subject: 'page',
    });
    const translationAssist = useTranslationAssist({
        enabled: can.suggestTranslation && can.update,
        subject: 'page',
        sourceLocale: locales.default,
    });
    const sourceTranslation = form.data.translations[locales.default];
    const sourceLanguage =
        locales.available.find((locale) => locale.code === locales.default)
            ?.native ?? locales.default;

    /** Copies a translation draft into a tab, after the request resolved. */
    function applyDraft(code: string, draft: TranslationDraft) {
        const changes: Partial<TranslationState> = {
            title: draft.title,
            meta_description: draft.metaDescription,
            ...(typeof draft.body === 'string'
                ? { content_format: 'markdown', body_markdown: draft.body }
                : {
                      content_format: 'tiptap',
                      body: JSON.stringify(draft.body),
                  }),
            ...(manualSlugs[code] ? {} : { slug: slugify(draft.title) }),
        };

        form.setData((data) => ({
            ...data,
            translations: {
                ...data.translations,
                [code]: { ...data.translations[code], ...changes },
            },
        }));
    }

    async function translateInto(code: string): Promise<string | null> {
        if (!translationAssist) {
            return null;
        }

        // The draft keeps the format of the source body; a tab with its own
        // content or a saved format cannot take it without a conversion.
        const canSwitchFormat =
            savedContentFormat(page.translations[code]) === null &&
            !hasBody(form.data.translations[code]);

        if (
            form.data.translations[code].content_format !==
                sourceTranslation.content_format &&
            !canSwitchFormat
        ) {
            return t('admin.pages.bodyFormatMismatch');
        }

        const result = await translationAssist(code, {
            title: sourceTranslation.title,
            metaDescription: sourceTranslation.meta_description,
            body: usesMarkdown(sourceTranslation)
                ? sourceTranslation.body_markdown
                : parseDocument(sourceTranslation.body),
        });

        if ('error' in result) {
            return result.error;
        }

        applyDraft(code, result.draft);

        return null;
    }

    const richTextLabels: RichTextFieldLabels = {
        blocks: richTextBlockLabels(t),
        toolbar: t('admin.richText.toolbar'),
        heading2: t('admin.richText.heading2'),
        heading3: t('admin.richText.heading3'),
        heading4: t('admin.richText.heading4'),
        bold: t('admin.richText.bold'),
        italic: t('admin.richText.italic'),
        underline: t('admin.richText.underline'),
        strike: t('admin.richText.strike'),
        code: t('admin.richText.code'),
        codeBlock: t('admin.richText.codeBlock'),
        alignLeft: t('admin.richText.alignLeft'),
        alignCenter: t('admin.richText.alignCenter'),
        alignRight: t('admin.richText.alignRight'),
        bulletList: t('admin.richText.bulletList'),
        orderedList: t('admin.richText.orderedList'),
        blockquote: t('admin.richText.blockquote'),
        horizontalRule: t('admin.richText.horizontalRule'),
        table: t('admin.richText.table'),
        tableAddRow: t('admin.richText.tableAddRow'),
        tableAddColumn: t('admin.richText.tableAddColumn'),
        tableDeleteRow: t('admin.richText.tableDeleteRow'),
        tableDeleteColumn: t('admin.richText.tableDeleteColumn'),
        tableToggleHeader: t('admin.richText.tableToggleHeader'),
        tableDelete: t('admin.richText.tableDelete'),
        link: t('admin.richText.link'),
        unlink: t('admin.richText.unlink'),
        linkDialogTitle: t('admin.richText.linkDialogTitle'),
        linkUrlLabel: t('admin.richText.linkUrlLabel'),
        linkUrlHint: t('admin.richText.linkUrlHint'),
        linkSubmit: t('admin.richText.linkSubmit'),
        linkCancel: t('admin.richText.linkCancel'),
        linkClose: t('admin.richText.linkClose'),
        linkInvalid: t('admin.richText.linkInvalid'),
        fullPreview: {
            open: t('editor.fullPreview'),
            title: t('editor.previewTitle'),
            close: t('actions.close'),
        },
    };

    const markdownLabels: MarkdownFieldLabels = {
        ...richTextLabels,
        mode: t('admin.markdown.mode'),
        visual: t('admin.markdown.visual'),
        source: t('admin.markdown.source'),
        preview: t('admin.markdown.preview'),
        blocked: {
            table: t('admin.markdown.blocked.table'),
            html: t('admin.markdown.blocked.html'),
            footnote: t('admin.markdown.blocked.footnote'),
            link: t('admin.markdown.blocked.link'),
            image: t('admin.markdown.blocked.image'),
            roundtrip: t('admin.markdown.blocked.roundtrip'),
        },
        copy: t('admin.markdown.copy'),
        copied: t('admin.markdown.copied'),
    };

    function localeState(code: string): string {
        if (localeHasErrors(code)) {
            return t('admin.pages.localeHasErrors');
        }

        if (code === locales.default) {
            return t('admin.pages.localeRequired');
        }

        return form.data.translations[code]?.title.trim()
            ? t('admin.pages.localeOptional')
            : t('admin.pages.localeMissing');
    }

    const otherLocalesWithErrors = locales.available
        .filter(
            (locale) =>
                locale.code !== activeLocale && localeHasErrors(locale.code),
        )
        .map((locale) => locale.native);

    return (
        <Stack gap="relaxed">
            <PageHeader
                density="compact"
                title={
                    pageId === null
                        ? t('admin.pages.createTitle')
                        : t('admin.pages.editTitle')
                }
                description={t('admin.pages.description')}
                actions={
                    pageId !== null ? (
                        <>
                            {previewUrl ? (
                                <Button
                                    variant="outline"
                                    href={previewUrl}
                                    external
                                >
                                    <ExternalLink aria-hidden="true" />
                                    {t('admin.pages.preview', {
                                        language: activeLanguage,
                                    })}
                                </Button>
                            ) : (
                                <Button variant="outline" disabled>
                                    <ExternalLink aria-hidden="true" />
                                    {t('admin.pages.preview', {
                                        language: activeLanguage,
                                    })}
                                </Button>
                            )}
                            {form.data.layout_mode === 'sections' && (
                                <Button
                                    variant="outline"
                                    href={pageSectionsIndex(pageId)}
                                >
                                    {t('admin.pages.sections.manage')}
                                </Button>
                            )}
                            {can.duplicate && (
                                <Button
                                    variant="outline"
                                    isPending={isDuplicating}
                                    onClick={duplicateRecord}
                                >
                                    {t('admin.pages.duplicate')}
                                </Button>
                            )}
                            {can.delete && (
                                <Button
                                    variant="ghost"
                                    onClick={() => setIsDeleteOpen(true)}
                                >
                                    {t('admin.pages.delete')}
                                </Button>
                            )}
                        </>
                    ) : undefined
                }
            />

            {pageId !== null && (
                <Text variant="caption" tone="muted">
                    {!previewUrl
                        ? t('admin.pages.previewUnavailable')
                        : form.isDirty
                          ? t('admin.pages.previewUnsaved')
                          : t('admin.pages.previewHint')}
                </Text>
            )}

            {generalErrors.length > 0 && (
                <Alert
                    tone="danger"
                    title={t('admin.pages.errorSummaryTitle')}
                    description={generalErrors.join(' ')}
                />
            )}

            {otherLocalesWithErrors.length > 0 && (
                <Alert
                    tone="danger"
                    title={t('admin.pages.errorsInOtherLanguages', {
                        languages: otherLocalesWithErrors.join(', '),
                    })}
                />
            )}

            <SelectField
                name="layout_mode"
                label={t('admin.pages.fields.layoutMode')}
                description={t('admin.pages.fields.layoutModeHelp')}
                value={form.data.layout_mode}
                disabled={!can.update}
                onChange={(value: string) =>
                    form.setData(
                        'layout_mode',
                        value === 'sections' ? 'sections' : 'rich_text',
                    )
                }
                options={[
                    {
                        value: 'rich_text',
                        label: t('admin.pages.layoutModes.rich_text'),
                    },
                    {
                        value: 'sections',
                        label: t('admin.pages.layoutModes.sections'),
                    },
                ]}
            />

            <Tabs
                ariaLabel={t('admin.pages.fields.locale')}
                value={activeLocale}
                onValueChange={setActiveLocale}
                items={locales.available.map((locale) => {
                    const code = locale.code;
                    const state = form.data.translations[code];
                    const values: TranslationValues = {
                        ...state,
                        body: parseDocument(state.body),
                    };
                    const isDefault = code === locales.default;
                    const prefix = errorPrefix(code);
                    const assist = seoMetaAssist?.({
                        locale: code,
                        title: values.title,
                        body: values.body,
                        bodyMarkdown: usesMarkdown(values)
                            ? values.body_markdown
                            : undefined,
                    });

                    return {
                        value: code,
                        label: t('admin.pages.localeTabLabel', {
                            language: locale.native,
                            state: localeState(code),
                        }),
                        content: (
                            <Stack gap="default">
                                {translationAssist && !isDefault && (
                                    <TranslationAssist
                                        sourceLanguage={sourceLanguage}
                                        targetLanguage={locale.native}
                                        hasSource={
                                            sourceTranslation.title.trim() !==
                                            ''
                                        }
                                        hasTargetContent={
                                            values.title.trim() !== '' ||
                                            values.meta_description.trim() !==
                                                '' ||
                                            (usesMarkdown(values)
                                                ? values.body_markdown.trim() !==
                                                  ''
                                                : !isEmptyDocument(values.body))
                                        }
                                        onTranslate={() => translateInto(code)}
                                    />
                                )}
                                <ResourceForm<TranslationValues>
                                    stickyActions
                                    values={values}
                                    errors={Object.fromEntries(
                                        TRANSLATION_FIELDS.map((field) => [
                                            field,
                                            errors[`${prefix}${field}`],
                                        ]),
                                    )}
                                    onChange={(name, value) =>
                                        handleChange(code, name, value)
                                    }
                                    onSubmit={submit}
                                    readOnly={!can.update}
                                    isPending={form.processing}
                                    cancelHref={pagesIndex()}
                                    labels={{
                                        submit: form.processing
                                            ? t('admin.pages.saving')
                                            : t('admin.pages.save'),
                                        cancel: t('admin.pages.cancel'),
                                        errorSummaryTitle: t(
                                            'admin.pages.errorSummaryTitle',
                                        ),
                                    }}
                                    sections={[
                                        {
                                            id: `translation-${code}`,
                                            title: locale.native,
                                            description: localeState(code),
                                            fields: [
                                                {
                                                    type: 'text',
                                                    name: 'title',
                                                    label: t(
                                                        'admin.pages.fields.title',
                                                    ),
                                                    hint: isDefault
                                                        ? undefined
                                                        : t(
                                                              'admin.pages.fields.titleHelp',
                                                          ),
                                                    required: isDefault,
                                                },
                                                {
                                                    type: 'text',
                                                    name: 'slug',
                                                    label: t(
                                                        'admin.pages.fields.slug',
                                                    ),
                                                    hint: t(
                                                        'admin.pages.fields.slugHelp',
                                                    ),
                                                    required: isDefault,
                                                    assist: assist?.slug,
                                                },
                                                ...(savedContentFormat(
                                                    page.translations[code],
                                                ) === null
                                                    ? [
                                                          contentFormatField(
                                                              t,
                                                              values.content_format,
                                                              hasBody(
                                                                  form.data
                                                                      .translations[
                                                                      code
                                                                  ],
                                                              ),
                                                          ),
                                                      ]
                                                    : []),
                                                usesMarkdown(values)
                                                    ? {
                                                          type: 'markdown' as const,
                                                          name: 'body_markdown' as const,
                                                          label: t(
                                                              'admin.pages.fields.body',
                                                          ),
                                                          labels: markdownLabels,
                                                          imagePicker,
                                                      }
                                                    : {
                                                          type: 'richText' as const,
                                                          name: 'body' as const,
                                                          label: t(
                                                              'admin.pages.fields.body',
                                                          ),
                                                          labels: richTextLabels,
                                                          imagePicker,
                                                          linkPicker:
                                                              contentLinkPicker(
                                                                  locale.code,
                                                              ),
                                                      },
                                                {
                                                    type: 'select',
                                                    name: 'status',
                                                    label: t(
                                                        'admin.pages.fields.status',
                                                    ),
                                                    options: [
                                                        {
                                                            value: 'draft',
                                                            label: t(
                                                                'admin.pages.status.draft',
                                                            ),
                                                        },
                                                        {
                                                            value: 'published',
                                                            label: t(
                                                                'admin.pages.status.published',
                                                            ),
                                                            disabled:
                                                                !can.publish,
                                                        },
                                                    ],
                                                },
                                            ],
                                        },
                                        {
                                            id: `seo-${code}`,
                                            collapsible: true,
                                            title: t('admin.seo.title'),
                                            description: t(
                                                'admin.seo.description',
                                            ),
                                            fields: [
                                                {
                                                    type: 'text',
                                                    name: 'seo_title',
                                                    label: t(
                                                        'admin.seo.fields.title',
                                                    ),
                                                    hint: t(
                                                        'admin.seo.fields.titleHelp',
                                                        {
                                                            length: values
                                                                .seo_title
                                                                .length,
                                                        },
                                                    ),
                                                },
                                                {
                                                    type: 'textarea',
                                                    name: 'meta_description',
                                                    label: t(
                                                        'admin.pages.fields.metaDescription',
                                                    ),
                                                    hint: `${t('admin.pages.fields.metaDescriptionHelp')} ${t(
                                                        'admin.pages.fields.metaDescriptionCounter',
                                                        {
                                                            length: values
                                                                .meta_description
                                                                .length,
                                                        },
                                                    )}`,
                                                    rows: 3,
                                                    assist: fieldAssists(
                                                        assist?.metaDescription,
                                                        textRewriteAssist?.({
                                                            text: values.meta_description,
                                                            maxLength:
                                                                META_DESCRIPTION_MAX,
                                                        }),
                                                    ),
                                                },
                                                {
                                                    type: 'text',
                                                    name: 'focus_keyword',
                                                    label: t(
                                                        'admin.seo.fields.keyword',
                                                    ),
                                                    hint: t(
                                                        'admin.seo.fields.keywordHelp',
                                                    ),
                                                },
                                                {
                                                    type: 'image',
                                                    name: 'og_image_media_id',
                                                    label: t(
                                                        'admin.seo.fields.image',
                                                    ),
                                                    hint: t(
                                                        'admin.seo.fields.imageHelp',
                                                    ),
                                                    picker: imagePicker,
                                                    labels: {
                                                        choose: t(
                                                            'admin.seo.image.choose',
                                                        ),
                                                        change: t(
                                                            'admin.seo.image.change',
                                                        ),
                                                        remove: t(
                                                            'admin.seo.image.remove',
                                                        ),
                                                        empty: t(
                                                            'admin.seo.image.empty',
                                                        ),
                                                        preview: t(
                                                            'admin.seo.image.preview',
                                                        ),
                                                    },
                                                },
                                                {
                                                    type: 'switch',
                                                    name: 'noindex',
                                                    label: t(
                                                        'admin.seo.fields.noindex',
                                                    ),
                                                    hint: t(
                                                        'admin.seo.fields.noindexHelp',
                                                    ),
                                                },
                                            ],
                                            footer: (
                                                <SeoInsights
                                                    locale={code}
                                                    path={`${isDefault ? '' : `/${code}`}/${values.slug}`}
                                                    title={values.title}
                                                    seoTitle={values.seo_title}
                                                    metaDescription={
                                                        values.meta_description
                                                    }
                                                    fallbackDescription={firstParagraph(
                                                        usesMarkdown(values)
                                                            ? values.body_markdown
                                                            : values.body,
                                                    )}
                                                    slug={values.slug}
                                                    keyword={
                                                        values.focus_keyword
                                                    }
                                                    noindex={values.noindex}
                                                    text={
                                                        form.data
                                                            .layout_mode ===
                                                        'sections'
                                                            ? null
                                                            : plainText(
                                                                  values,
                                                                  usesMarkdown(
                                                                      values,
                                                                  ),
                                                              )
                                                    }
                                                    imageUrl={
                                                        values.og_image_media_id
                                                            ? imagePicker.previewUrl(
                                                                  Number(
                                                                      values.og_image_media_id,
                                                                  ),
                                                              )
                                                            : null
                                                    }
                                                />
                                            ),
                                        },
                                    ]}
                                />
                            </Stack>
                        ),
                    };
                })}
            />

            {pageId !== null && (
                <ConflictDialog
                    open={isConflictOpen}
                    onOpenChange={setIsConflictOpen}
                    title={t('admin.pages.conflictTitle')}
                    description={t('admin.pages.conflictDescription')}
                    reloadLabel={t('admin.pages.conflictReload')}
                    onReload={reloadLatest}
                    overwriteLabel={t('admin.pages.cancel')}
                    onOverwrite={() => setIsConflictOpen(false)}
                />
            )}

            {pageId !== null && can.delete && (
                <ConfirmDialog
                    open={isDeleteOpen}
                    onOpenChange={setIsDeleteOpen}
                    title={t('admin.pages.deleteTitle')}
                    description={t('admin.pages.deleteDescription', {
                        days: editor.trashDays,
                    })}
                    confirmLabel={t('admin.pages.deleteConfirm')}
                    cancelLabel={t('admin.pages.cancel')}
                    closeLabel={t('actions.close')}
                    tone="destructive"
                    isPending={isDeleting}
                    onConfirm={confirmDelete}
                />
            )}
        </Stack>
    );
}

function localeHasErrorsIn(keys: string[], code: string): boolean {
    return keys.some((key) => key.startsWith(errorPrefix(code)));
}
