import { Head, router, usePage } from '@inertiajs/react';
import { Copy, Eye, Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { SavedViewsMenu } from '@/components/admin/saved-views-menu';
import {
    Badge,
    Button,
    ConfirmDialog,
    Link,
    ResourceTable,
    Stack,
    Text,
    Inline,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { tableSortLabels } from '@/lib/table-sort-labels';
import { index as adminIndex } from '@/routes/admin';
import {
    create as articlesCreate,
    destroy as articlesDestroy,
    duplicate as articlesDuplicate,
    edit as articlesEdit,
    index as articlesIndex,
} from '@/routes/admin/articles';

type ArticleRow = App.Data.Admin.Articles.ArticleListItemData;

export default function AdminArticlesIndex() {
    const { items, pagination, filters, locales, can } =
        usePage<App.Data.Admin.Articles.ArticleIndexData>().props;
    const { t, formatDate, locale: adminLocale } = useTranslation();
    /** Mirrors `ListArticlesRequest::defaultContentLocale()`. */
    const defaultContentLocale = locales.available.some(
        (locale) => locale.code === adminLocale,
    )
        ? adminLocale
        : locales.default;
    const [articleToDelete, setArticleToDelete] = useState<ArticleRow | null>(
        null,
    );
    const [isDeleting, setIsDeleting] = useState(false);
    const [isDuplicating, setIsDuplicating] = useState(false);

    const localeName = (code: string) =>
        locales.available.find((locale) => locale.code === code)?.native ??
        code;

    /** A published record opens read-only without the right to publish. */
    const canEdit = (row: ArticleRow) =>
        can.update && (can.publish || !row.hasPublished);
    const rowTitle = (row: ArticleRow) =>
        row.title || t('admin.articles.untitled');

    function confirmDelete() {
        if (!articleToDelete) {
            return;
        }

        setIsDeleting(true);
        router.delete(articlesDestroy.url(articleToDelete.id), {
            preserveScroll: true,
            onSuccess: () => setArticleToDelete(null),
            onFinish: () => setIsDeleting(false),
        });
    }

    return (
        <>
            <Head title={t('admin.articles.title')} />

            <ResourceTable<ArticleRow>
                url={articlesIndex()}
                header={{
                    title: t('admin.articles.title'),
                    description: t('admin.articles.description'),
                    actions: (
                        <Inline gap="tight">
                            <SavedViewsMenu list="admin.articles.index" />
                            {can.create && (
                                <Button href={articlesCreate()}>
                                    {t('admin.articles.create')}
                                </Button>
                            )}
                        </Inline>
                    ),
                }}
                emptyAction={
                    can.create ? (
                        <Button href={articlesCreate()}>
                            {t('admin.articles.create')}
                        </Button>
                    ) : undefined
                }
                rows={items}
                rowKey={(row) => row.id}
                pagination={pagination}
                filters={filters}
                searchable
                labels={{
                    caption: t('admin.articles.tableCaption'),
                    sort: tableSortLabels(t),
                    searchLabel: t('admin.articles.searchLabel'),
                    searchPlaceholder: t('admin.articles.searchPlaceholder'),
                    searchClear: t('admin.articles.searchClear'),
                    clearFilters: t('admin.articles.clearFilters'),
                    emptyTitle: t('admin.articles.emptyTitle'),
                    emptyDescription: t('admin.articles.emptyDescription'),
                    noResultsTitle: t('admin.articles.emptyFilteredTitle'),
                    noResultsDescription: t(
                        'admin.articles.emptyFilteredDescription',
                    ),
                    errorTitle: t('admin.articles.errorTitle'),
                    errorRetry: t('admin.articles.errorRetry'),
                    previousPage: t('admin.articles.previousPage'),
                    nextPage: t('admin.articles.nextPage'),
                    paginationSummary: (range) =>
                        t('admin.articles.paginationSummary', range),
                }}
                filterFields={[
                    {
                        name: 'status',
                        label: t('admin.articles.filterStatusLabel'),
                        defaultValue: 'all',
                        options: [
                            {
                                value: 'all',
                                label: t('admin.articles.filterAll'),
                            },
                            {
                                value: 'draft',
                                label: t('admin.articles.status.draft'),
                            },
                            {
                                value: 'published',
                                label: t('admin.articles.status.published'),
                            },
                            {
                                value: 'scheduled',
                                label: t('admin.articles.status.scheduled'),
                            },
                        ],
                    },
                    {
                        name: 'locale',
                        label: t('admin.articles.filterLocaleLabel'),
                        defaultValue: defaultContentLocale,
                        options: locales.available.map((locale) => ({
                            value: locale.code,
                            label: locale.native,
                        })),
                    },
                ]}
                columns={[
                    {
                        key: 'title',
                        priority: 'primary',
                        label: t('admin.articles.columnTitle'),
                        sortable: true,
                        render: (row) => (
                            <Stack gap="none">
                                <Link
                                    href={articlesEdit(row.id)}
                                    tone="default"
                                >
                                    {rowTitle(row)}
                                </Link>
                                {row.locale !== filters.locale && (
                                    <Text variant="caption" tone="muted">
                                        {t('admin.articles.missingTranslation')}
                                    </Text>
                                )}
                            </Stack>
                        ),
                    },
                    {
                        key: 'status',
                        sortable: true,
                        priority: 'status',
                        label: t('admin.articles.columnStatus'),
                        render: (row) => (
                            <Badge
                                tone={
                                    row.scheduled
                                        ? 'primary'
                                        : row.status === 'published'
                                          ? 'success'
                                          : 'neutral'
                                }
                            >
                                {row.scheduled
                                    ? t('admin.articles.status.scheduled')
                                    : t(`admin.articles.status.${row.status}`)}
                            </Badge>
                        ),
                    },
                    {
                        key: 'published_at',
                        sortable: true,
                        priority: 'secondary',
                        label: t('admin.articles.columnPublishedAt'),
                        render: (row) =>
                            row.publishedAt ? formatDate(row.publishedAt) : '—',
                    },
                    {
                        key: 'locales',
                        priority: 'card',
                        label: t('admin.articles.columnLocales'),
                        render: (row) =>
                            row.locales.map(localeName).join(', ') || '—',
                    },
                    {
                        key: 'updated_at',
                        priority: 'optional',
                        label: t('admin.articles.columnUpdatedAt'),
                        sortable: true,
                        render: (row) =>
                            row.updatedAt ? formatDate(row.updatedAt) : '—',
                    },
                ]}
                rowActions={{
                    label: (row) =>
                        t('admin.articles.rowActionsLabel', {
                            title: rowTitle(row),
                        }),
                    items: (row) => [
                        {
                            id: 'edit',
                            label: canEdit(row)
                                ? t('admin.articles.actionEdit')
                                : t('admin.articles.actionView'),
                            icon: canEdit(row) ? Pencil : Eye,
                            onSelect: () =>
                                router.visit(articlesEdit.url(row.id)),
                        },
                        ...(can.duplicate
                            ? [
                                  {
                                      id: 'duplicate',
                                      label: t(
                                          'admin.articles.actionDuplicate',
                                      ),
                                      icon: Copy,
                                      disabled: isDuplicating,
                                      onSelect: () => {
                                          setIsDuplicating(true);
                                          router.post(
                                              articlesDuplicate.url(row.id),
                                              undefined,
                                              {
                                                  onFinish: () =>
                                                      setIsDuplicating(false),
                                              },
                                          );
                                      },
                                  },
                              ]
                            : []),
                        ...(can.delete
                            ? [
                                  {
                                      id: 'delete',
                                      label: t('admin.articles.actionDelete'),
                                      icon: Trash2,
                                      tone: 'destructive' as const,
                                      onSelect: () => setArticleToDelete(row),
                                  },
                              ]
                            : []),
                    ],
                }}
            />

            <ConfirmDialog
                open={articleToDelete !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setArticleToDelete(null);
                    }
                }}
                title={t('admin.articles.deleteTitle')}
                description={t('admin.articles.deleteDescription')}
                confirmLabel={t('admin.articles.deleteConfirm')}
                cancelLabel={t('admin.articles.cancel')}
                closeLabel={t('actions.close')}
                tone="destructive"
                isPending={isDeleting}
                onConfirm={confirmDelete}
            />
        </>
    );
}

AdminArticlesIndex.layout = {
    breadcrumbs: [
        {
            title: 'admin.dashboard',
            href: adminIndex(),
        },
        {
            title: 'admin.articles.title',
            href: articlesIndex(),
        },
    ],
};
