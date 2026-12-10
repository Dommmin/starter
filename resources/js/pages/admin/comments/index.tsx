import { Head, router, usePage } from '@inertiajs/react';
import { Check, EyeOff, ExternalLink, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { SavedViewsMenu } from '@/components/admin/saved-views-menu';
import {
    Badge,
    ConfirmDialog,
    ResourceTable,
    type ResourceListFilters,
    type ResourceListPagination,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { tableSortLabels } from '@/lib/table-sort-labels';
import { index as adminIndex } from '@/routes/admin';
import {
    approve,
    destroy,
    hide,
    index as commentsIndex,
} from '@/routes/admin/comments';

type CommentRow = {
    id: number;
    body: string;
    authorName: string | null;
    articleTitle: string | null;
    articleUrl: string | null;
    locale: string;
    status: App.Enums.CommentStatus;
    isReply: boolean;
    createdAt: string | null;
};

type CommentsPageProps = {
    items: CommentRow[];
    pagination: ResourceListPagination;
    filters: ResourceListFilters;
    can: { moderate: boolean; delete: boolean };
};

const STATUS_TONE = {
    pending: 'primary',
    approved: 'success',
    hidden: 'neutral',
} as const;

export default function AdminCommentsIndex() {
    const { items, pagination, filters, can } =
        usePage<CommentsPageProps>().props;
    const { t, formatDate } = useTranslation();
    const [toDelete, setToDelete] = useState<CommentRow | null>(null);
    const [isDeleting, setIsDeleting] = useState(false);

    return (
        <>
            <Head title={t('admin.comments.title')} />

            <ResourceTable<CommentRow>
                url={commentsIndex()}
                header={{
                    title: t('admin.comments.title'),
                    description: t('admin.comments.description'),
                    actions: <SavedViewsMenu list="admin.comments.index" />,
                }}
                rows={items}
                rowKey={(row) => row.id}
                pagination={pagination}
                filters={filters}
                searchable
                labels={{
                    caption: t('admin.comments.caption'),
                    sort: tableSortLabels(t),
                    searchLabel: t('admin.comments.search'),
                    searchPlaceholder: t('admin.comments.searchPlaceholder'),
                    searchClear: t('admin.comments.searchClear'),
                    clearFilters: t('admin.comments.clear'),
                    emptyTitle: t('admin.comments.emptyTitle'),
                    emptyDescription: t('admin.comments.emptyDescription'),
                    errorTitle: t('admin.comments.errorTitle'),
                    errorRetry: t('admin.comments.retry'),
                    previousPage: t('admin.comments.previous'),
                    nextPage: t('admin.comments.next'),
                    paginationSummary: (range) =>
                        t('admin.comments.summary', range),
                }}
                filterFields={[
                    {
                        name: 'status',
                        label: t('admin.comments.filter'),
                        defaultValue: 'pending',
                        options: (
                            ['pending', 'approved', 'hidden', 'all'] as const
                        ).map((value) => ({
                            value,
                            label: t(`admin.comments.${value}`),
                        })),
                    },
                ]}
                columns={[
                    {
                        key: 'body',
                        priority: 'primary',
                        label: t('admin.comments.colBody'),
                        render: (row) =>
                            row.isReply
                                ? `${t('admin.comments.reply')}: ${row.body}`
                                : row.body,
                    },
                    {
                        key: 'author',
                        priority: 'card',
                        label: t('admin.comments.colAuthor'),
                        render: (row) =>
                            row.authorName ??
                            t('admin.comments.removedAccount'),
                    },
                    {
                        key: 'article',
                        priority: 'card',
                        label: t('admin.comments.colArticle'),
                        render: (row) =>
                            `${row.articleTitle ?? '—'} (${row.locale})`,
                    },
                    {
                        key: 'status',
                        sortable: true,
                        priority: 'status',
                        label: t('admin.comments.colStatus'),
                        render: (row) => (
                            <Badge tone={STATUS_TONE[row.status]}>
                                {t(`admin.comments.${row.status}`)}
                            </Badge>
                        ),
                    },
                    {
                        key: 'created_at',
                        priority: 'optional',
                        label: t('admin.comments.colDate'),
                        sortable: true,
                        render: (row) =>
                            row.createdAt ? formatDate(row.createdAt) : '—',
                    },
                ]}
                rowActions={{
                    label: (row) =>
                        t('admin.comments.actionsFor', {
                            name:
                                row.authorName ??
                                t('admin.comments.removedAccount'),
                        }),
                    items: (row) => [
                        ...(can.moderate && row.status !== 'approved'
                            ? [
                                  {
                                      id: 'approve',
                                      label: t('admin.comments.approve'),
                                      icon: Check,
                                      onSelect: () =>
                                          router.patch(
                                              approve.url(row.id),
                                              {},
                                              { preserveScroll: true },
                                          ),
                                  },
                              ]
                            : []),
                        ...(can.moderate && row.status !== 'hidden'
                            ? [
                                  {
                                      id: 'hide',
                                      label: t('admin.comments.hide'),
                                      icon: EyeOff,
                                      onSelect: () =>
                                          router.patch(
                                              hide.url(row.id),
                                              {},
                                              { preserveScroll: true },
                                          ),
                                  },
                              ]
                            : []),
                        ...(row.articleUrl
                            ? [
                                  {
                                      id: 'open',
                                      label: t('admin.comments.open'),
                                      icon: ExternalLink,
                                      onSelect: () =>
                                          window.location.assign(
                                              row.articleUrl!,
                                          ),
                                  },
                              ]
                            : []),
                        ...(can.delete
                            ? [
                                  {
                                      id: 'delete',
                                      label: t('admin.comments.delete'),
                                      icon: Trash2,
                                      tone: 'destructive' as const,
                                      onSelect: () => setToDelete(row),
                                  },
                              ]
                            : []),
                    ],
                }}
            />

            <ConfirmDialog
                open={toDelete !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setToDelete(null);
                    }
                }}
                title={t('admin.comments.deleteTitle')}
                description={t('admin.comments.deleteDescription')}
                confirmLabel={t('admin.comments.delete')}
                cancelLabel={t('admin.comments.cancel')}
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

AdminCommentsIndex.layout = {
    breadcrumbs: [
        { title: 'admin.dashboard', href: adminIndex() },
        { title: 'admin.comments.title', href: commentsIndex() },
    ],
};
