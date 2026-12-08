import { router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import {
    Alert,
    Button,
    ConfirmDialog,
    ConflictDialog,
    PageHeader,
    ResourceForm,
    Stack,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import {
    destroy,
    edit,
    index,
    store,
    update,
} from '@/routes/admin/article-series';

type EditorProps = App.Data.Admin.ArticleSeries.ArticleSeriesEditorData;

/** Flat editor state: `name_{locale}` per language. */
type FormValues = Record<`name_${string}`, string>;

export type ArticleSeriesEditorProps = {
    editor: EditorProps;
};

/** Shared create/edit screen of a series. */
export function ArticleSeriesEditor({ editor }: ArticleSeriesEditorProps) {
    const record = editor.series;
    const recordId = record.id;
    const locales = editor.locales.available.map((locale) => locale.code);
    const defaultLocale = editor.locales.default;
    const { t } = useTranslation();
    const form = useForm<FormValues>(
        Object.fromEntries(
            locales.map((locale) => [
                `name_${locale}`,
                record.name[locale] ?? '',
            ]),
        ) as FormValues,
    );
    const [isConflictOpen, setIsConflictOpen] = useState(false);
    const [isDeleteOpen, setIsDeleteOpen] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);

    // The request uses `name.pl`; the flat editor reads `name_pl`.
    const errors: Partial<Record<string, string>> = {};
    for (const [key, message] of Object.entries(
        form.errors as Partial<Record<string, string>>,
    )) {
        errors[key.replace(/^name\.(\w+)$/, 'name_$1')] = message;
    }
    const generalErrors = Object.entries(errors)
        .filter(([key]) => key !== 'conflict' && !/^name_\w+$/.test(key))
        .map(([, message]) => message ?? '')
        .filter((message) => message !== '');

    useEffect(() => {
        if (!form.isDirty) {
            return;
        }

        return router.on('before', (event) => {
            const visit = event.detail.visit;

            if (
                visit.method !== 'get' ||
                visit.url.pathname === window.location.pathname
            ) {
                return;
            }

            if (!window.confirm(t('admin.articleSeries.unsavedChanges'))) {
                event.preventDefault();
            }
        });
    }, [form.isDirty, t]);

    function change(name: string, value: string) {
        form.setData((data) => ({ ...data, [name]: value }) as FormValues);
    }

    function submit() {
        form.transform((data) => ({
            name: Object.fromEntries(
                locales.map((locale) => [locale, data[`name_${locale}`]]),
            ),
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
                title={
                    recordId === null
                        ? t('admin.articleSeries.createTitle')
                        : t('admin.articleSeries.editTitle')
                }
                description={t('admin.articleSeries.editorDescription')}
                actions={
                    recordId !== null && editor.canDelete ? (
                        <Button
                            variant="destructive"
                            onClick={() => setIsDeleteOpen(true)}
                        >
                            {t('admin.articleSeries.delete')}
                        </Button>
                    ) : undefined
                }
            />

            {generalErrors.length > 0 && (
                <Alert
                    tone="danger"
                    title={t('admin.articleSeries.errorSummaryTitle')}
                    description={generalErrors.join(' ')}
                />
            )}

            <ResourceForm<FormValues>
                values={form.data}
                errors={errors}
                onChange={(name, value) => change(name, value)}
                onSubmit={submit}
                readOnly={!editor.canUpdate}
                isPending={form.processing}
                cancelHref={index()}
                labels={{
                    submit: form.processing
                        ? t('admin.articleSeries.saving')
                        : t('admin.articleSeries.save'),
                    cancel: t('admin.articleSeries.cancel'),
                    errorSummaryTitle: t(
                        'admin.articleSeries.errorSummaryTitle',
                    ),
                }}
                sections={[
                    {
                        id: 'details',
                        title: t('admin.articleSeries.detailsTitle'),
                        fields: locales.map((locale) => ({
                            type: 'text' as const,
                            name: `name_${locale}` as const,
                            label: t('admin.articleSeries.fields.name', {
                                language: languageLabel(locale),
                            }),
                            required: locale === defaultLocale,
                        })),
                    },
                ]}
            />

            {recordId !== null && (
                <ConflictDialog
                    open={isConflictOpen}
                    onOpenChange={setIsConflictOpen}
                    title={t('admin.articleSeries.conflictTitle')}
                    description={t('admin.articleSeries.conflict')}
                    reloadLabel={t('admin.articleSeries.conflictReload')}
                    onReload={reloadLatest}
                    overwriteLabel={t('admin.articleSeries.cancel')}
                    onOverwrite={() => setIsConflictOpen(false)}
                />
            )}

            {recordId !== null && editor.canDelete && (
                <ConfirmDialog
                    open={isDeleteOpen}
                    onOpenChange={setIsDeleteOpen}
                    title={t('admin.articleSeries.deleteTitle')}
                    description={t('admin.articleSeries.deleteDescription')}
                    confirmLabel={t('admin.articleSeries.deleteConfirm')}
                    cancelLabel={t('admin.articleSeries.cancel')}
                    closeLabel={t('actions.close')}
                    tone="destructive"
                    isPending={isDeleting}
                    onConfirm={confirmDelete}
                />
            )}
        </Stack>
    );
}
