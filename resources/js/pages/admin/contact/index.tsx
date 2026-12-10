import { Head, router, usePage } from '@inertiajs/react';
import { Eye } from 'lucide-react';
import { SavedViewsMenu } from '@/components/admin/saved-views-menu';
import {
    Button,
    Inline,
    Link,
    ResourceTable,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { tableSortLabels } from '@/lib/table-sort-labels';
import { index as adminIndex } from '@/routes/admin';
import { destroyMany, exportMethod, index, show } from '@/routes/admin/contact';
import { ContactCategoryBadge, contactCategoryLabels } from './category-badge';
import { ContactStatusBadge } from './status-badge';

type Row = App.Data.Admin.Contact.ContactMessageListItemData;
type IndexProps = App.Data.Admin.Contact.ContactMessageIndexData;

/**
 * Admin list of contact form messages with their delivery status and AI
 * category.
 */
export default function AdminContactIndex() {
    const { items, pagination, filters, can, exportMaxRows } =
        usePage<IndexProps>().props;
    const isExportTooLarge = pagination.total > exportMaxRows;
    const { t, formatDate } = useTranslation();

    const deleteMessages = (keys: string[]): Promise<void> =>
        new Promise((resolve, reject) => {
            router.delete(destroyMany.url(), {
                data: { ids: keys.map(Number) },
                preserveScroll: true,
                onSuccess: () => resolve(),
                onError: () => reject(new Error('validation')),
                // Global handling still shows the HTTP or network error.
                onHttpException: () => reject(new Error('http')),
                onNetworkError: () => reject(new Error('network')),
            });
        });

    return (
        <>
            <Head title={t('admin.contact.title')} />

            <ResourceTable<Row>
                url={index()}
                header={{
                    title: t('admin.contact.title'),
                    description:
                        can.export && isExportTooLarge
                            ? `${t('admin.contact.description')} ${t('admin.contact.exportTooLarge', { max: exportMaxRows })}`
                            : t('admin.contact.description'),
                    actions: (
                        <Inline gap="tight">
                            <SavedViewsMenu list="admin.contact.index" />
                            {can.export && (
                                <Button
                                    variant="outline"
                                    href={exportMethod({
                                        query: { ...filters },
                                    })}
                                    download
                                    disabled={isExportTooLarge}
                                >
                                    {t('admin.contact.export')}
                                </Button>
                            )}
                        </Inline>
                    ),
                }}
                rows={items}
                rowKey={(row) => row.id}
                pagination={pagination}
                filters={filters}
                searchable
                labels={{
                    caption: t('admin.contact.tableCaption'),
                    sort: tableSortLabels(t),
                    searchLabel: t('admin.contact.searchLabel'),
                    searchPlaceholder: t('admin.contact.searchPlaceholder'),
                    searchClear: t('admin.contact.searchClear'),
                    clearFilters: t('admin.contact.clearFilters'),
                    emptyTitle: t('admin.contact.emptyTitle'),
                    emptyDescription: t('admin.contact.emptyDescription'),
                    noResultsTitle: t('admin.contact.emptyFilteredTitle'),
                    noResultsDescription: t(
                        'admin.contact.emptyFilteredDescription',
                    ),
                    errorTitle: t('admin.contact.errorTitle'),
                    errorRetry: t('admin.contact.errorRetry'),
                    previousPage: t('admin.contact.previousPage'),
                    nextPage: t('admin.contact.nextPage'),
                    paginationSummary: (range) =>
                        t('admin.contact.paginationSummary', range),
                }}
                filterFields={[
                    {
                        name: 'status',
                        label: t('admin.contact.fields.status'),
                        defaultValue: 'all',
                        options: [
                            {
                                value: 'all',
                                label: t('admin.contact.filterAll'),
                            },
                            {
                                value: 'pending',
                                label: t('admin.contact.statuses.pending'),
                            },
                            {
                                value: 'sent',
                                label: t('admin.contact.statuses.sent'),
                            },
                            {
                                value: 'failed',
                                label: t('admin.contact.statuses.failed'),
                            },
                        ],
                    },
                    {
                        name: 'category',
                        label: t('admin.contact.fields.category'),
                        defaultValue: 'all',
                        options: [
                            {
                                value: 'all',
                                label: t('admin.contact.filterAllCategories'),
                            },
                            ...Object.entries(contactCategoryLabels(t)).map(
                                ([value, label]) => ({ value, label }),
                            ),
                        ],
                    },
                ]}
                columns={[
                    {
                        key: 'name',
                        sortable: true,
                        priority: 'primary',
                        label: t('admin.contact.fields.name'),
                        render: (row) => (
                            <Link href={show(row.id)} tone="default">
                                {row.name}
                            </Link>
                        ),
                    },
                    {
                        key: 'email',
                        sortable: true,
                        priority: 'card',
                        label: t('admin.contact.fields.email'),
                        render: (row) => row.email,
                    },
                    {
                        key: 'status',
                        sortable: true,
                        priority: 'status',
                        label: t('admin.contact.fields.status'),
                        render: (row) => (
                            <ContactStatusBadge status={row.status} />
                        ),
                    },
                    {
                        key: 'category',
                        priority: 'status',
                        label: t('admin.contact.fields.category'),
                        render: (row) => (
                            <ContactCategoryBadge category={row.category} />
                        ),
                    },
                    {
                        key: 'created_at',
                        priority: 'secondary',
                        label: t('admin.contact.fields.createdAt'),
                        sortable: true,
                        render: (row) =>
                            row.createdAt ? formatDate(row.createdAt) : '—',
                    },
                ]}
                bulkActions={
                    can.delete
                        ? {
                              label: t('table.bulkActions'),
                              selectAllLabel: t('table.selectAll'),
                              selectRowLabel: (row) =>
                                  t('table.selectRow', { label: row.name }),
                              selectedSummary: (count) =>
                                  t('table.selected', {}, count),
                              clearLabel: t('table.clearSelection'),
                              actions: [
                                  {
                                      id: 'delete',
                                      label: t('admin.contact.bulkDelete'),
                                      tone: 'destructive',
                                      confirm: {
                                          title: t(
                                              'admin.contact.bulkDeleteTitle',
                                          ),
                                          description: (count) =>
                                              t(
                                                  'admin.contact.bulkDeleteDescription',
                                                  {},
                                                  count,
                                              ),
                                          confirmLabel: t(
                                              'admin.contact.bulkDeleteConfirm',
                                          ),
                                          cancelLabel: t('actions.cancel'),
                                          closeLabel: t('actions.close'),
                                      },
                                      onRun: deleteMessages,
                                  },
                              ],
                          }
                        : undefined
                }
                rowActions={{
                    label: (row) =>
                        t('admin.contact.rowActionsLabel', { name: row.name }),
                    items: (row) => [
                        {
                            id: 'show',
                            label: t('admin.contact.actionShow'),
                            icon: Eye,
                            onSelect: () => router.visit(show.url(row.id)),
                        },
                    ],
                }}
            />
        </>
    );
}

AdminContactIndex.layout = {
    breadcrumbs: [
        { title: 'admin.dashboard', href: adminIndex() },
        { title: 'admin.contact.title', href: index() },
    ],
};
