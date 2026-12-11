import type { FormDataConvertible } from '@inertiajs/core';
import { router, useForm, usePage } from '@inertiajs/react';
import { ExternalLink } from 'lucide-react';
import { useState } from 'react';
import {
    Alert,
    Button,
    ConfirmDialog,
    ConflictDialog,
    PageHeader,
    ResourceForm,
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
import { multiSelectLabels } from '@/lib/multi-select-labels';
import { slugify } from '@/lib/slug';
import {
    destroy as articlesDestroy,
    duplicate as articlesDuplicate,
    edit as articlesEdit,
    index as articlesIndex,
    store as articlesStore,
    update as articlesUpdate,
} from '@/routes/admin/articles';

type EditorData = App.Data.Admin.Articles.ArticleEditorData;
type TranslationFormData = App.Data.Admin.Articles.ArticleTranslationFormData;

/** Local, editable state of one language version (snake_case = request keys). */
type TranslationValues = {
    title: string;
    slug: string;
    excerpt: string;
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
    published_on: string;
};

/** Values of one language tab: its translation plus the shared cover and tags. */
type TabValues = TranslationValues & {
    cover_media_id: string;
    tag_ids: string[];
    comments_enabled: boolean;
    series_id: string;
    series_part: string;
};

/**
 * Request-ready form state. The rich text body is kept serialised because
 * Inertia form data must be JSON-convertible, while Tiptap node attributes
 * are open (`unknown`).
 */
type TranslationState = Omit<TranslationValues, 'body'> & { body: string };

type ArticleFormState = {
    cover_media_id: string;
    tag_ids: string[];
    comments_enabled: boolean;
    series_id: string;
    series_part: string;
    translations: Record<string, TranslationState>;
};

/** Mirrors the `meta_description` rule of the request (`max:320`). */
const META_DESCRIPTION_MAX = 320;

/** Mirrors the `excerpt` rule of the request (`max:500`). */
const EXCERPT_MAX = 500;

const TRANSLATION_FIELDS = [
    'title',
    'slug',
    'excerpt',
    'meta_description',
    'seo_title',
    'focus_keyword',
    'noindex',
    'og_image_media_id',
    'body',
    'body_markdown',
    'status',
    'published_on',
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

/** The select cannot hold an empty option value, so "no series" has its own. */
const NO_SERIES = 'none';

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
        excerpt: translation?.excerpt ?? '',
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
        published_on: translation?.publishedOn ?? '',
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

export type ArticleFormProps = {
    editor: EditorData;
};

/**
 * Shared create/edit screen of an article: one tab per active public locale
 * (each a `ResourceForm` submitting all languages and the shared cover at
 * once), auto-slug, optimistic-lock conflict handling and deletion.
 */
export function ArticleForm({ editor }: ArticleFormProps) {
    const { article, locales, can } = editor;
    const articleId = article.id;
    const { t } = useTranslation();
    const hasComments = !usePage().props.disabledModules?.includes('comments');

    const form = useForm<ArticleFormState>({
        cover_media_id:
            article.coverMediaId === null ? '' : String(article.coverMediaId),
        tag_ids: article.tagIds.map(String),
        comments_enabled: article.commentsEnabled,
        series_id: article.seriesId === null ? '' : String(article.seriesId),
        series_part:
            article.seriesPart === null ? '' : String(article.seriesPart),
        translations: Object.fromEntries(
            locales.available.map((locale) => [
                locale.code,
                toState(
                    article.translations[locale.code],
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
                    (article.translations[locale.code]?.slug ?? '') !== '',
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
                key !== 'cover_media_id' &&
                key !== 'tag_ids' &&
                !key.startsWith('tag_ids.') &&
                !locales.available.some((locale) =>
                    TRANSLATION_FIELDS.some(
                        (field) =>
                            key === `${errorPrefix(locale.code)}${field}`,
                    ),
                ),
        )
        .map((key) => errors[key] as string);

    useUnsavedChangesGuard(form.isDirty, t('admin.articles.unsavedChanges'));

    function updateTranslation(
        code: string,
        changes: Partial<TranslationState>,
    ) {
        form.setData('translations', {
            ...form.data.translations,
            [code]: { ...form.data.translations[code], ...changes },
        });
    }

    function handleChange<Key extends keyof TabValues>(
        code: string,
        name: Key,
        value: TabValues[Key],
    ) {
        if (name === 'cover_media_id') {
            form.setData('cover_media_id', value as string);

            return;
        }

        if (name === 'comments_enabled') {
            form.setData('comments_enabled', value as boolean);

            return;
        }

        if (name === 'series_id' || name === 'series_part') {
            form.setData(name, value as string);

            return;
        }

        if (name === 'tag_ids') {
            form.setData('tag_ids', value as string[]);

            return;
        }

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
            cover_media_id:
                data.cover_media_id === '' ? null : Number(data.cover_media_id),
            tag_ids: data.tag_ids.map(Number),
            series_id:
                data.series_id === '' || data.series_id === NO_SERIES
                    ? null
                    : Number(data.series_id),
            series_part:
                data.series_part === '' ? null : Number(data.series_part),
            // Not sent while the module is off, so the stored value stays.
            ...(hasComments ? { comments_enabled: data.comments_enabled } : {}),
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
            ...(articleId !== null
                ? { updated_at: article.updatedAt ?? '' }
                : {}),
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

        if (articleId === null) {
            form.submit(articlesStore(), options);
        } else {
            form.submit(articlesUpdate(articleId), options);
        }
    }

    function reloadLatest() {
        if (articleId === null) {
            return;
        }

        setIsConflictOpen(false);
        router.visit(articlesEdit.url(articleId), { preserveState: false });
    }

    /** Copies the saved article; unsaved edits are not part of the copy. */
    function duplicateRecord() {
        if (articleId === null) {
            return;
        }

        if (
            form.isDirty &&
            !window.confirm(t('admin.articles.unsavedChanges'))
        ) {
            return;
        }

        setIsDuplicating(true);
        router.post(articlesDuplicate.url(articleId), undefined, {
            onFinish: () => setIsDuplicating(false),
        });
    }

    function confirmDelete() {
        if (articleId === null) {
            return;
        }

        setIsDeleting(true);
        router.delete(articlesDestroy.url(articleId), {
            onFinish: () => setIsDeleting(false),
        });
    }

    const imagePicker = useMediaImagePicker();
    const contentLinkPicker = useContentLinkPicker();
    const seoMetaAssist = useSeoMetaAssist({
        enabled: can.suggestSeo && can.update,
        subject: 'article',
    });
    const textRewriteAssist = useTextRewriteAssist({
        enabled: can.rewriteText && can.update,
        subject: 'article',
    });
    const coverPicker = {
        ...imagePicker,
        labels: {
            ...imagePicker.labels,
            dialogTitle: t('admin.articles.cover.choose'),
            submit: t('admin.articles.cover.choose'),
        },
    };
    const translationAssist = useTranslationAssist({
        enabled: can.suggestTranslation && can.update,
        subject: 'article',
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
            excerpt: draft.excerpt,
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
            savedContentFormat(article.translations[code]) === null &&
            !hasBody(form.data.translations[code]);

        if (
            form.data.translations[code].content_format !==
                sourceTranslation.content_format &&
            !canSwitchFormat
        ) {
            return t('admin.articles.bodyFormatMismatch');
        }

        const result = await translationAssist(code, {
            title: sourceTranslation.title,
            excerpt: sourceTranslation.excerpt,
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
            return t('admin.articles.localeHasErrors');
        }

        if (code === locales.default) {
            return t('admin.articles.localeRequired');
        }

        return form.data.translations[code]?.title.trim()
            ? t('admin.articles.localeOptional')
            : t('admin.articles.localeMissing');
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
                    articleId === null
                        ? t('admin.articles.createTitle')
                        : t('admin.articles.editTitle')
                }
                description={t('admin.articles.description')}
                actions={
                    articleId !== null ? (
                        <>
                            {previewUrl ? (
                                <Button
                                    variant="outline"
                                    href={previewUrl}
                                    external
                                >
                                    <ExternalLink aria-hidden="true" />
                                    {t('admin.articles.preview', {
                                        language: activeLanguage,
                                    })}
                                </Button>
                            ) : (
                                <Button variant="outline" disabled>
                                    <ExternalLink aria-hidden="true" />
                                    {t('admin.articles.preview', {
                                        language: activeLanguage,
                                    })}
                                </Button>
                            )}
                            {can.duplicate && (
                                <Button
                                    variant="outline"
                                    isPending={isDuplicating}
                                    onClick={duplicateRecord}
                                >
                                    {t('admin.articles.duplicate')}
                                </Button>
                            )}
                            {can.delete && (
                                <Button
                                    variant="ghost"
                                    onClick={() => setIsDeleteOpen(true)}
                                >
                                    {t('admin.articles.delete')}
                                </Button>
                            )}
                        </>
                    ) : undefined
                }
            />

            {articleId !== null && (
                <Text variant="caption" tone="muted">
                    {!previewUrl
                        ? t('admin.articles.previewUnavailable')
                        : form.isDirty
                          ? t('admin.articles.previewUnsaved')
                          : t('admin.articles.previewHint')}
                </Text>
            )}

            {generalErrors.length > 0 && (
                <Alert
                    tone="danger"
                    title={t('admin.articles.errorSummaryTitle')}
                    description={generalErrors.join(' ')}
                />
            )}

            {otherLocalesWithErrors.length > 0 && (
                <Alert
                    tone="danger"
                    title={t('admin.articles.errorsInOtherLanguages', {
                        languages: otherLocalesWithErrors.join(', '),
                    })}
                />
            )}

            <Tabs
                ariaLabel={t('admin.articles.fields.locale')}
                value={activeLocale}
                onValueChange={setActiveLocale}
                items={locales.available.map((locale) => {
                    const code = locale.code;
                    const state = form.data.translations[code];
                    const values: TabValues = {
                        ...state,
                        body: parseDocument(state.body),
                        cover_media_id: form.data.cover_media_id,
                        tag_ids: form.data.tag_ids,
                        comments_enabled: form.data.comments_enabled,
                        series_id: form.data.series_id,
                        series_part: form.data.series_part,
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
                        label: t('admin.articles.localeTabLabel', {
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
                                            values.excerpt.trim() !== '' ||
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
                                <ResourceForm<TabValues>
                                    stickyActions
                                    tabs={{
                                        label: t('admin.articles.editorTabs'),
                                        items: [
                                            {
                                                id: 'content',
                                                label: t(
                                                    'admin.articles.contentTab',
                                                ),
                                            },
                                            {
                                                id: 'seo',
                                                label: t(
                                                    'admin.articles.seoTab',
                                                ),
                                            },
                                        ],
                                    }}
                                    values={values}
                                    errors={{
                                        ...Object.fromEntries(
                                            TRANSLATION_FIELDS.map((field) => [
                                                field,
                                                errors[`${prefix}${field}`],
                                            ]),
                                        ),
                                        cover_media_id: errors.cover_media_id,
                                        series_id: errors.series_id,
                                        series_part: errors.series_part,
                                        tag_ids:
                                            errors.tag_ids ??
                                            errors[
                                                errorKeys.find((key) =>
                                                    key.startsWith('tag_ids.'),
                                                ) ?? ''
                                            ],
                                    }}
                                    onChange={(name, value) =>
                                        handleChange(code, name, value)
                                    }
                                    onSubmit={submit}
                                    readOnly={!can.update}
                                    isPending={form.processing}
                                    cancelHref={articlesIndex()}
                                    labels={{
                                        submit: form.processing
                                            ? t('admin.articles.saving')
                                            : t('admin.articles.save'),
                                        cancel: t('admin.articles.cancel'),
                                        errorSummaryTitle: t(
                                            'admin.articles.errorSummaryTitle',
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
                                                        'admin.articles.fields.title',
                                                    ),
                                                    hint: isDefault
                                                        ? undefined
                                                        : t(
                                                              'admin.articles.fields.titleHelp',
                                                          ),
                                                    required: isDefault,
                                                },
                                                {
                                                    type: 'text',
                                                    name: 'slug',
                                                    label: t(
                                                        'admin.articles.fields.slug',
                                                    ),
                                                    hint: t(
                                                        'admin.articles.fields.slugHelp',
                                                    ),
                                                    required: isDefault,
                                                    assist: assist?.slug,
                                                },
                                                {
                                                    type: 'textarea',
                                                    name: 'excerpt',
                                                    label: t(
                                                        'admin.articles.fields.excerpt',
                                                    ),
                                                    hint: t(
                                                        'admin.articles.fields.excerptHelp',
                                                    ),
                                                    rows: 3,
                                                    assist: textRewriteAssist?.(
                                                        {
                                                            text: values.excerpt,
                                                            maxLength:
                                                                EXCERPT_MAX,
                                                        },
                                                    ),
                                                },
                                                ...(savedContentFormat(
                                                    article.translations[code],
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
                                                              'admin.articles.fields.body',
                                                          ),
                                                          labels: markdownLabels,
                                                          imagePicker,
                                                      }
                                                    : {
                                                          type: 'richText' as const,
                                                          name: 'body' as const,
                                                          label: t(
                                                              'admin.articles.fields.body',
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
                                                        'admin.articles.fields.status',
                                                    ),
                                                    options: [
                                                        {
                                                            value: 'draft',
                                                            label: t(
                                                                'admin.articles.status.draft',
                                                            ),
                                                        },
                                                        {
                                                            value: 'published',
                                                            label: t(
                                                                'admin.articles.status.published',
                                                            ),
                                                            disabled:
                                                                !can.publish,
                                                        },
                                                    ],
                                                },
                                                {
                                                    type: 'date',
                                                    name: 'published_on',
                                                    label: t(
                                                        'admin.articles.fields.publishedOn',
                                                    ),
                                                    hint: t(
                                                        'admin.articles.fields.publishedOnHelp',
                                                    ),
                                                },
                                            ],
                                        },
                                        {
                                            id: `cover-${code}`,
                                            collapsible: true,
                                            title: t(
                                                'admin.articles.coverSection',
                                            ),
                                            description: t(
                                                'admin.articles.coverSectionDescription',
                                            ),
                                            fields: [
                                                {
                                                    type: 'image',
                                                    name: 'cover_media_id',
                                                    label: t(
                                                        'admin.articles.fields.cover',
                                                    ),
                                                    hint: t(
                                                        'admin.articles.fields.coverHelp',
                                                    ),
                                                    picker: coverPicker,
                                                    labels: {
                                                        choose: t(
                                                            'admin.articles.cover.choose',
                                                        ),
                                                        change: t(
                                                            'admin.articles.cover.change',
                                                        ),
                                                        remove: t(
                                                            'admin.articles.cover.remove',
                                                        ),
                                                        empty: t(
                                                            'admin.articles.cover.empty',
                                                        ),
                                                        preview: t(
                                                            'admin.articles.cover.preview',
                                                        ),
                                                    },
                                                },
                                            ],
                                        },
                                        {
                                            id: `tags-${code}`,
                                            collapsible: true,
                                            title: t(
                                                'admin.articles.tagsSection',
                                            ),
                                            description: t(
                                                'admin.articles.tagsSectionDescription',
                                            ),
                                            fields: [
                                                {
                                                    type: 'multiSelect',
                                                    name: 'tag_ids',
                                                    label: t(
                                                        'admin.articles.fields.tags',
                                                    ),
                                                    hint:
                                                        editor.tagOptions
                                                            .length === 0
                                                            ? t(
                                                                  'admin.articles.fields.tagsEmpty',
                                                              )
                                                            : undefined,
                                                    options:
                                                        editor.tagOptions.map(
                                                            (option) => ({
                                                                value: String(
                                                                    option.id,
                                                                ),
                                                                label: option.label,
                                                            }),
                                                        ),
                                                    labels: multiSelectLabels(
                                                        t,
                                                    ),
                                                    max: editor.maxTags,
                                                },
                                                ...(hasComments
                                                    ? [
                                                          {
                                                              type: 'switch' as const,
                                                              name: 'comments_enabled' as const,
                                                              label: t(
                                                                  'admin.articles.fields.commentsEnabled',
                                                              ),
                                                          },
                                                      ]
                                                    : []),
                                            ],
                                        },
                                        {
                                            id: `series-${code}`,
                                            collapsible: true,
                                            title: t(
                                                'admin.articles.seriesSection',
                                            ),
                                            description: t(
                                                'admin.articles.seriesSectionDescription',
                                            ),
                                            fields: [
                                                {
                                                    type: 'select',
                                                    name: 'series_id',
                                                    label: t(
                                                        'admin.articles.fields.series',
                                                    ),
                                                    options: [
                                                        {
                                                            value: NO_SERIES,
                                                            label: t(
                                                                'admin.articles.fields.seriesNone',
                                                            ),
                                                        },
                                                        ...editor.seriesOptions.map(
                                                            (option) => ({
                                                                value: String(
                                                                    option.id,
                                                                ),
                                                                label: option.label,
                                                            }),
                                                        ),
                                                    ],
                                                    placeholder: t(
                                                        'admin.articles.fields.seriesNone',
                                                    ),
                                                },
                                                {
                                                    type: 'number',
                                                    name: 'series_part',
                                                    label: t(
                                                        'admin.articles.fields.seriesPart',
                                                    ),
                                                    hint: t(
                                                        'admin.articles.fields.seriesPartHelp',
                                                    ),
                                                    min: 1,
                                                    max: 999,
                                                    step: 1,
                                                },
                                            ],
                                        },
                                        {
                                            id: `seo-${code}`,
                                            tab: 'seo',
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
                                                        'admin.articles.fields.metaDescription',
                                                    ),
                                                    hint: `${t('admin.articles.fields.metaDescriptionHelp')} ${t(
                                                        'admin.articles.fields.metaDescriptionCounter',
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
                                                    path={`${isDefault ? '' : `/${code}`}/articles/${values.slug}`}
                                                    title={values.title}
                                                    seoTitle={values.seo_title}
                                                    metaDescription={
                                                        values.meta_description
                                                    }
                                                    fallbackDescription={
                                                        values.excerpt ||
                                                        firstParagraph(
                                                            usesMarkdown(values)
                                                                ? values.body_markdown
                                                                : values.body,
                                                        )
                                                    }
                                                    slug={values.slug}
                                                    keyword={
                                                        values.focus_keyword
                                                    }
                                                    noindex={values.noindex}
                                                    text={plainText(
                                                        values,
                                                        usesMarkdown(values),
                                                    )}
                                                    imageUrl={
                                                        values.og_image_media_id ||
                                                        form.data.cover_media_id
                                                            ? imagePicker.previewUrl(
                                                                  Number(
                                                                      values.og_image_media_id ||
                                                                          form
                                                                              .data
                                                                              .cover_media_id,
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

            {articleId !== null && (
                <ConflictDialog
                    open={isConflictOpen}
                    onOpenChange={setIsConflictOpen}
                    title={t('admin.articles.conflictTitle')}
                    description={t('admin.articles.conflictDescription')}
                    reloadLabel={t('admin.articles.conflictReload')}
                    onReload={reloadLatest}
                    overwriteLabel={t('admin.articles.cancel')}
                    onOverwrite={() => setIsConflictOpen(false)}
                />
            )}

            {articleId !== null && can.delete && (
                <ConfirmDialog
                    open={isDeleteOpen}
                    onOpenChange={setIsDeleteOpen}
                    title={t('admin.articles.deleteTitle')}
                    description={t('admin.articles.deleteDescription', {
                        days: editor.trashDays,
                    })}
                    confirmLabel={t('admin.articles.deleteConfirm')}
                    cancelLabel={t('admin.articles.cancel')}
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
