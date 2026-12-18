import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import {
    Alert,
    Button,
    ConfirmDialog,
    ConflictDialog,
    PageHeader,
    ResourceForm,
    Stack,
} from '@/design-system/primitives';
import { useUnsavedChangesGuard } from '@/hooks/use-unsaved-changes-guard';
import { useTranslation } from '@/i18n';
import { multiSelectLabels } from '@/lib/multi-select-labels';
import {
    destroy,
    edit,
    index,
    store,
    update,
} from '@/routes/admin/article-ctas';

type EditorProps = App.Data.Admin.ArticleCtas.ArticleCtaEditorData;

const TEXT_FIELDS = ['title', 'text', 'button_label', 'url'] as const;
type TextField = (typeof TEXT_FIELDS)[number];

const LABELS: Record<TextField, string> = {
    title: 'admin.articleCtas.fields.title',
    text: 'admin.articleCtas.fields.text',
    button_label: 'admin.articleCtas.fields.buttonLabel',
    url: 'admin.articleCtas.fields.url',
};

/** Flat editor state: `{field}__{locale}` per language and the settings. */
type FormValues = Record<`${TextField}__${string}`, string> & {
    tag_ids: string[];
    lead_magnet_id: string;
    enabled: boolean;
    is_default: boolean;
    sort_order: string;
};

/** Radix Select has no empty value, so "a link" needs its own. */
const NO_MATERIAL = 'none';

const textKey = (field: TextField, locale: string) =>
    `${field}__${locale}` as const;

export type ArticleCtaEditorProps = {
    editor: EditorProps;
};

/** Shared create/edit screen of a call to action box. */
export function ArticleCtaEditor({ editor }: ArticleCtaEditorProps) {
    const record = editor.cta;
    const recordId = record.id;
    const locales = editor.locales.available.map((locale) => locale.code);
    const defaultLocale = editor.locales.default;
    const { t } = useTranslation();
    const form = useForm<FormValues>({
        ...Object.fromEntries(
            locales.flatMap((locale) =>
                TEXT_FIELDS.map((field) => [
                    textKey(field, locale),
                    record.content[locale]?.[field] ?? '',
                ]),
            ),
        ),
        tag_ids: record.tagIds.map(String),
        lead_magnet_id:
            record.leadMagnetId === null
                ? NO_MATERIAL
                : String(record.leadMagnetId),
        enabled: record.enabled,
        is_default: record.isDefault,
        sort_order: String(record.sortOrder),
    } as FormValues);
    const [isConflictOpen, setIsConflictOpen] = useState(false);
    const [isDeleteOpen, setIsDeleteOpen] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);

    // The request uses `content.pl.title`; the flat editor reads `title__pl`.
    const errors: Partial<Record<string, string>> = {};
    for (const [key, message] of Object.entries(
        form.errors as Partial<Record<string, string>>,
    )) {
        errors[
            key
                .replace(/^content\.(\w+)\.(\w+)$/, '$2__$1')
                .replace(/^tag_ids\.\d+$/, 'tag_ids')
        ] = message;
    }
    const generalErrors = Object.entries(errors)
        .filter(([key]) => key !== 'conflict' && !(key in form.data))
        .map(([, message]) => message ?? '')
        .filter((message) => message !== '');

    useUnsavedChangesGuard(form.isDirty, t('admin.articleCtas.unsavedChanges'));

    function change(name: string, value: unknown) {
        form.setData((data) => ({ ...data, [name]: value }) as FormValues);
    }

    function submit() {
        form.transform((data) => ({
            content: Object.fromEntries(
                locales.map((locale) => [
                    locale,
                    Object.fromEntries(
                        TEXT_FIELDS.map((field) => [
                            field,
                            data[textKey(field, locale)],
                        ]),
                    ),
                ]),
            ),
            tag_ids: data.tag_ids.map(Number),
            lead_magnet_id:
                data.lead_magnet_id === NO_MATERIAL
                    ? null
                    : Number(data.lead_magnet_id),
            enabled: data.enabled,
            is_default: data.is_default,
            sort_order: Number(data.sort_order || 0),
            ...(recordId !== null ? { updated_at: record.updatedAt } : {}),
        }));

        const options = {
            preserveScroll: true,
            onSuccess: () => form.setDefaults(),
            onError: (received: Partial<Record<string, string>>) => {
                if (received.conflict) {
                    setIsConflictOpen(true);
                }
            },
        };

        if (recordId === null) {
            form.submit(store(), options);
        } else {
            form.submit(update(recordId), options);
        }
    }

    function reloadLatest() {
        if (recordId === null) {
            return;
        }

        setIsConflictOpen(false);
        router.visit(edit.url(recordId), { preserveState: false });
    }

    function confirmDelete() {
        if (recordId === null) {
            return;
        }

        setIsDeleting(true);
        router.delete(destroy.url(recordId), {
            onFinish: () => setIsDeleting(false),
        });
    }

    const languageLabel = (code: string) =>
        editor.locales.available.find((locale) => locale.code === code)
            ?.native ?? code;

    return (
        <Stack gap="relaxed">
            <PageHeader
                density="compact"
                title={
                    recordId === null
                        ? t('admin.articleCtas.createTitle')
                        : t('admin.articleCtas.editTitle')
                }
                description={t('admin.articleCtas.editorDescription')}
                actions={
                    recordId !== null && editor.canDelete ? (
                        <Button
                            variant="ghost"
                            onClick={() => setIsDeleteOpen(true)}
                        >
                            {t('admin.articleCtas.delete')}
                        </Button>
                    ) : undefined
                }
            />

            {generalErrors.length > 0 && (
                <Alert
                    tone="danger"
                    title={t('admin.articleCtas.errorSummaryTitle')}
                    description={generalErrors.join(' ')}
                />
            )}

            <ResourceForm<FormValues>
                stickyActions
                values={form.data}
                errors={errors}
                onChange={(name, value) => change(name, value)}
                onSubmit={submit}
                readOnly={!editor.canUpdate}
                isPending={form.processing}
                cancelHref={index()}
                labels={{
                    submit: form.processing
                        ? t('admin.articleCtas.saving')
                        : t('admin.articleCtas.save'),
                    cancel: t('admin.articleCtas.cancel'),
                    errorSummaryTitle: t('admin.articleCtas.errorSummaryTitle'),
                }}
                sections={[
                    ...locales.map((locale) => ({
                        id: `content-${locale}`,
                        title: t('admin.articleCtas.contentTitle', {
                            language: languageLabel(locale),
                        }),
                        description:
                            locale === defaultLocale
                                ? undefined
                                : t('admin.articleCtas.contentOptional'),
                        fields: TEXT_FIELDS.map((field) => ({
                            type:
                                field === 'text'
                                    ? ('textarea' as const)
                                    : ('text' as const),
                            name: textKey(field, locale),
                            label: t(LABELS[field]),
                            hint:
                                field === 'url'
                                    ? t('admin.articleCtas.fields.urlHelp')
                                    : undefined,
                            required: locale === defaultLocale,
                        })),
                    })),
                    {
                        id: 'display',
                        title: t('admin.articleCtas.displayTitle'),
                        fields: [
                            {
                                type: 'multiSelect',
                                name: 'tag_ids',
                                label: t('admin.articleCtas.fields.tags'),
                                hint: t('admin.articleCtas.fields.tagsHelp'),
                                options: editor.tagOptions.map((option) => ({
                                    value: String(option.id),
                                    label: option.label,
                                })),
                                labels: multiSelectLabels(t),
                            },
                            {
                                type: 'select',
                                name: 'lead_magnet_id',
                                label: t('admin.articleCtas.fields.leadMagnet'),
                                hint: t(
                                    'admin.articleCtas.fields.leadMagnetHelp',
                                ),
                                options: [
                                    {
                                        value: NO_MATERIAL,
                                        label: t(
                                            'admin.articleCtas.fields.noMaterial',
                                        ),
                                    },
                                    ...editor.magnetOptions.map((option) => ({
                                        value: String(option.id),
                                        label: option.label,
                                    })),
                                ],
                            },
                            {
                                type: 'switch',
                                name: 'enabled',
                                label: t('admin.articleCtas.fields.enabled'),
                            },
                            {
                                type: 'switch',
                                name: 'is_default',
                                label: t('admin.articleCtas.fields.isDefault'),
                                hint: t(
                                    'admin.articleCtas.fields.isDefaultHelp',
                                ),
                            },
                            {
                                type: 'number',
                                name: 'sort_order',
                                label: t('admin.articleCtas.fields.sortOrder'),
                                hint: t(
                                    'admin.articleCtas.fields.sortOrderHelp',
                                ),
                                min: 0,
                                max: 999,
                                step: 1,
                            },
                        ],
                    },
                ]}
            />

            {recordId !== null && (
                <ConflictDialog
                    open={isConflictOpen}
                    onOpenChange={setIsConflictOpen}
                    title={t('admin.articleCtas.conflictTitle')}
                    description={t('admin.articleCtas.conflict')}
                    reloadLabel={t('admin.articleCtas.conflictReload')}
                    onReload={reloadLatest}
                    overwriteLabel={t('admin.articleCtas.cancel')}
                    onOverwrite={() => setIsConflictOpen(false)}
                />
            )}

            {recordId !== null && editor.canDelete && (
                <ConfirmDialog
                    open={isDeleteOpen}
                    onOpenChange={setIsDeleteOpen}
                    title={t('admin.articleCtas.deleteTitle')}
                    description={t('admin.articleCtas.deleteDescription')}
                    confirmLabel={t('admin.articleCtas.deleteConfirm')}
                    cancelLabel={t('admin.articleCtas.cancel')}
                    closeLabel={t('actions.close')}
                    tone="destructive"
                    isPending={isDeleting}
                    onConfirm={confirmDelete}
                />
            )}
        </Stack>
    );
}
