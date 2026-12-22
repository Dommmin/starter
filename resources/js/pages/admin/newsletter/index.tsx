import { Head, router, usePage } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { useState } from 'react';
import { SavedViewsMenu } from '@/components/admin/saved-views-menu';
import {
    Badge,
    Button,
    ConfirmDialog,
    Inline,
    ResourceTable,
    type ResourceListFilters,
    type ResourceListPagination,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { tableSortLabels } from '@/lib/table-sort-labels';
import { index as adminIndex } from '@/routes/admin';
import {
    destroy,
    exportMethod,
    index as newsletterIndex,
} from '@/routes/admin/newsletter';
import { edit as editSettings } from '@/routes/admin/newsletter/settings';

type SubscriberRow = {
    id: number;
    email: string;
    locale: string;
    status: App.Enums.NewsletterStatus;
    source: string | null;
    createdAt: string | null;
};

type NewsletterPageProps = {
    items: SubscriberRow[];
    pagination: ResourceListPagination;
    filters: ResourceListFilters;
    can: { export: boolean; updateSettings: boolean; delete: boolean };
};

const STATUS_TONE = {
    pending: 'primary',
    active: 'success',
    unsubscribed: 'neutral',
    bounced: 'danger',
    complained: 'danger',
} as const;

export default function AdminNewsletterIndex() {
    const { items, pagination, filters, can } =
        usePage<NewsletterPageProps>().props;
    const { t, formatDate } = useTranslation();
    const [toDelete, setToDelete] = useState<SubscriberRow | null>(null);
    const [isDeleting, setIsDeleting] = useState(false);

    return (
        <>
            <Head title={t('admin.newsletter.title')} />

            <ResourceTable<SubscriberRow>
                url={newsletterIndex()}
                header={{
                    title: t('admin.newsletter.title'),
                    description: t('admin.newsletter.description'),
                    actions: (
                        <Inline gap="tight">
                            <SavedViewsMenu list="admin.newsletter.index" />
                            {can.export && (
                                <Button
                                    variant="outline"
                                    href={exportMethod({
                                        query: { ...filters },
                                    })}
                                    download
                                >
                                    {t('admin.newsletter.export')}
                                </Button>
                            )}
                            {can.updateSettings && (
                                <Button variant="outline" href={editSettings()}>
                                    {t('admin.newsletter.settings')}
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
                    caption: t('admin.newsletter.caption'),
                    sort: tableSortLabels(t),
                    searchLabel: t('admin.newsletter.search'),
                    searchPlaceholder: t('admin.newsletter.searchPlaceholder'),
                    searchClear: t('admin.newsletter.searchClear'),
                    clearFilters: t('admin.newsletter.clear'),
                    emptyTitle: t('admin.newsletter.emptyTitle'),
                    emptyDescription: t('admin.newsletter.emptyDescription'),
                    errorTitle: t('admin.newsletter.errorTitle'),
                    errorRetry: t('admin.newsletter.retry'),
                    previousPage: t('admin.newsletter.previous'),
                    nextPage: t('admin.newsletter.next'),
                    paginationSummary: (range) =>
                        t('admin.newsletter.summary', range),
                }}
                filterFields={[
                    {
                        name: 'status',
                        label: t('admin.newsletter.filter'),
                        defaultValue: 'all',
                        options: (
                            [
                                'all',
                                'active',
                                'pending',
                                'unsubscribed',
                                'bounced',
                                'complained',
                            ] as const
                        ).map((value) => ({
                            value,
                            label: t(`admin.newsletter.${value}`),
                        })),
                    },
                ]}
                columns={[
                    {
                        key: 'email',
                        sortable: true,
                        priority: 'primary',
                        label: t('admin.newsletter.colEmail'),
                        render: (row) => row.email,
                    },
                    {
                        key: 'locale',
                        priority: 'card',
                        label: t('admin.newsletter.colLocale'),
                        render: (row) => row.locale.toUpperCase(),
                    },
                    {
                        key: 'status',
                        sortable: true,
                        priority: 'status',
                        label: t('admin.newsletter.colStatus'),
                        render: (row) => (
                            <Badge tone={STATUS_TONE[row.status]}>
                                {t(`admin.newsletter.${row.status}`)}
                            </Badge>
                        ),
                    },
                    {
                        key: 'created_at',
                        priority: 'optional',
                        label: t('admin.newsletter.colDate'),
                        sortable: true,
                        render: (row) =>
                            row.createdAt ? formatDate(row.createdAt) : '—',
                    },
                ]}
                rowActions={{
                    label: (row) =>
                        t('admin.newsletter.actionsFor', { name: row.email }),
                    items: (row) =>
                        can.delete
                            ? [
                                  {
                                      id: 'delete',
                                      label: t('admin.newsletter.delete'),
                                      icon: Trash2,
                                      tone: 'destructive' as const,
                                      onSelect: () => setToDelete(row),
                                  },
                              ]
                            : [],
                }}
            />

            <ConfirmDialog
                open={toDelete !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setToDelete(null);
                    }
                }}
                title={t('admin.newsletter.deleteTitle')}
                description={t('admin.newsletter.deleteDescription')}
                confirmLabel={t('admin.newsletter.delete')}
                cancelLabel={t('admin.newsletter.cancel')}
                closeLabel={t('actions.close')}
                tone="destructive"
                isPending={isDeleting}
                onConfirm={() => {
                    if (!toDelete) {
                        return;
                    }

                    router.delete(destroy.url(toDelete.id), {
                        preserveScroll: true,
                        onStart: () => setIsDeleting(true),
                        onFinish: () => {
                            setIsDeleting(false);
                            setToDelete(null);
                        },
                    });
                }}
            />
        </>
    );
}

AdminNewsletterIndex.layout = {
    breadcrumbs: [
        { title: 'admin.dashboard', href: adminIndex() },
        { title: 'admin.newsletter.title', href: newsletterIndex() },
    ],
};
