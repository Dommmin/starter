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
import {
    destroy,
    edit,
    index,
    store,
    update,
} from '@/routes/admin/lead-magnets';

type EditorProps = App.Data.Admin.LeadMagnetEditorData;

const TEXT_FIELDS = ['title', 'description', 'cta_label'] as const;
type TextField = (typeof TEXT_FIELDS)[number];

const LABELS: Record<TextField, string> = {
    title: 'admin.leadMagnets.fields.title',
    description: 'admin.leadMagnets.fields.description',
    cta_label: 'admin.leadMagnets.fields.ctaLabel',
};

/** Radix Select has no empty value, so "no cover" needs its own. */
const NO_COVER = 'none';

/** Flat editor state: `{field}__{locale}` per language and the settings. */
type FormValues = Record<`${TextField}__${string}`, string> & {
    slug: string;
    media_asset_id: string;
    cover_media_id: string;
    enabled: boolean;
};

const textKey = (field: TextField, locale: string) =>
    `${field}__${locale}` as const;

export type LeadMagnetEditorProps = {
    editor: EditorProps;
};

/** Shared create/edit screen of a material. */
export function LeadMagnetEditor({ editor }: LeadMagnetEditorProps) {
    const record = editor.magnet;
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
        slug: record.slug,
        media_asset_id:
            record.mediaAssetId === null ? '' : String(record.mediaAssetId),
        cover_media_id:
            record.coverMediaId === null
                ? NO_COVER
                : String(record.coverMediaId),
        enabled: record.enabled,
    } as FormValues);
    const [isConflictOpen, setIsConflictOpen] = useState(false);
    const [isDeleteOpen, setIsDeleteOpen] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);

    // The request uses `content.pl.title`; the flat editor reads `title__pl`.
    const errors: Partial<Record<string, string>> = {};
    for (const [key, message] of Object.entries(
        form.errors as Partial<Record<string, string>>,
    )) {
        errors[key.replace(/^content\.(\w+)\.(\w+)$/, '$2__$1')] = message;
    }
    const generalErrors = Object.entries(errors)
        .filter(([key]) => key !== 'conflict' && !(key in form.data))
        .map(([, message]) => message ?? '')
        .filter((message) => message !== '');

    useUnsavedChangesGuard(form.isDirty, t('admin.leadMagnets.unsavedChanges'));

    function change(name: string, value: unknown) {
        form.setData((data) => ({ ...data, [name]: value }) as FormValues);
    }

    function submit() {
        form.transform((data) => ({
            slug: data.slug,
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
            media_asset_id:
                data.media_asset_id === '' ? null : Number(data.media_asset_id),
            cover_media_id:
                data.cover_media_id === NO_COVER
                    ? null
                    : Number(data.cover_media_id),
            enabled: data.enabled,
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
                        ? t('admin.leadMagnets.createTitle')
                        : t('admin.leadMagnets.editTitle')
                }
                description={t('admin.leadMagnets.editorDescription')}
                actions={
                    recordId !== null && editor.canDelete ? (
                        <Button
                            variant="ghost"
                            onClick={() => setIsDeleteOpen(true)}
                        >
                            {t('admin.leadMagnets.delete')}
                        </Button>
                    ) : undefined
                }
            />

            {generalErrors.length > 0 && (
                <Alert
                    tone="danger"
                    title={t('admin.leadMagnets.errorSummaryTitle')}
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
                        ? t('admin.leadMagnets.saving')
                        : t('admin.leadMagnets.save'),
                    cancel: t('admin.leadMagnets.cancel'),
                    errorSummaryTitle: t('admin.leadMagnets.errorSummaryTitle'),
                }}
                sections={[
                    ...locales.map((locale) => ({
                        id: `content-${locale}`,
                        title: t('admin.leadMagnets.contentTitle', {
                            language: languageLabel(locale),
                        }),
                        description:
                            locale === defaultLocale
                                ? undefined
                                : t('admin.leadMagnets.contentOptional'),
                        fields: TEXT_FIELDS.map((field) => ({
                            type:
                                field === 'description'
                                    ? ('textarea' as const)
                                    : ('text' as const),
                            name: textKey(field, locale),
                            label: t(LABELS[field]),
                            required: locale === defaultLocale,
                        })),
                    })),
                    {
                        id: 'file',
                        title: t('admin.leadMagnets.fileTitle'),
                        fields: [
                            {
                                type: 'text',
                                name: 'slug',
                                label: t('admin.leadMagnets.fields.slug'),
                                hint: t('admin.leadMagnets.fields.slugHelp'),
                                required: true,
                            },
                            {
                                type: 'select',
                                name: 'media_asset_id',
                                label: t('admin.leadMagnets.fields.file'),
                                hint: t('admin.leadMagnets.fields.fileHelp'),
                                required: true,
                                options: editor.fileOptions.map((option) => ({
                                    value: String(option.id),
                                    label: option.label,
                                })),
                            },
                            {
                                type: 'select',
                                name: 'cover_media_id',
                                label: t('admin.leadMagnets.fields.cover'),
                                hint: t('admin.leadMagnets.fields.coverHelp'),
                                options: [
                                    {
                                        value: NO_COVER,
                                        label: t(
                                            'admin.leadMagnets.fields.noCover',
                                        ),
                                    },
                                    ...editor.coverOptions.map((option) => ({
                                        value: String(option.id),
                                        label: option.label,
                                    })),
                                ],
                            },
                            {
                                type: 'switch',
                                name: 'enabled',
                                label: t('admin.leadMagnets.fields.enabled'),
                            },
                        ],
                    },
                ]}
            />

            {recordId !== null && (
                <ConflictDialog
                    open={isConflictOpen}
                    onOpenChange={setIsConflictOpen}
                    title={t('admin.leadMagnets.conflictTitle')}
                    description={t('admin.leadMagnets.conflict')}
                    reloadLabel={t('admin.leadMagnets.conflictReload')}
                    onReload={reloadLatest}
                    overwriteLabel={t('admin.leadMagnets.cancel')}
                    onOverwrite={() => setIsConflictOpen(false)}
                />
            )}

            {recordId !== null && editor.canDelete && (
                <ConfirmDialog
                    open={isDeleteOpen}
                    onOpenChange={setIsDeleteOpen}
                    title={t('admin.leadMagnets.deleteTitle')}
                    description={t('admin.leadMagnets.deleteDescription')}
                    confirmLabel={t('admin.leadMagnets.deleteConfirm')}
                    cancelLabel={t('admin.leadMagnets.cancel')}
                    closeLabel={t('actions.close')}
                    tone="destructive"
                    isPending={isDeleting}
                    onConfirm={confirmDelete}
                />
            )}
        </Stack>
    );
}
