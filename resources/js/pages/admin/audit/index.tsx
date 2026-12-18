import { Head, usePage } from '@inertiajs/react';
import { SavedViewsMenu } from '@/components/admin/saved-views-menu';
import { Link, ResourceTable, Text } from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { auditFieldLabel } from '@/lib/audit-field-label';
import { tableSortLabels } from '@/lib/table-sort-labels';
import { index as adminIndex } from '@/routes/admin';
import { index as auditIndex } from '@/routes/admin/audit';

type AuditRow = App.Data.Admin.Audit.AuditLogListItemData;

/** Value of a filter that is not set; the server treats it as no filter. */
const NO_FILTER = 'all';

export default function AdminAuditIndex() {
    const { items, pagination, filters, actions, subjectTypes, actors } =
        usePage<App.Data.Admin.Audit.AuditLogIndexData>().props;
    const { t, formatDate } = useTranslation();

    const actionLabel = (action: App.Enums.AuditAction) =>
        t(`admin.audit.actions.${action}`);

    const subjectLabel = (row: AuditRow) => {
        const type = t(`admin.audit.subjects.${row.subjectType}`, {
            defaultValue: row.subjectType,
        });

        return row.subjectId === null
            ? type
            : t('admin.audit.subjectLabel', { type, id: row.subjectId });
    };

    const subjectTypeLabel = (type: string) =>
        t(`admin.audit.subjectTypes.${type}`, { defaultValue: type });

    /**
     * A filter the list does not offer a picker for (record id, dates): it
     * arrives with the link from a record's history, stays across list
     * changes and is dropped by "clear filters".
     */
    const linkedFilter = (name: string, label: string) => {
        const value = (filters as Record<string, string>)[name] ?? NO_FILTER;

        return {
            name,
            label,
            defaultValue: NO_FILTER,
            options: [
                { value: NO_FILTER, label: t('admin.audit.filterAny') },
                ...(value === NO_FILTER ? [] : [{ value, label: value }]),
            ],
        };
    };

    return (
        <>
            <Head title={t('admin.audit.title')} />

            <ResourceTable<AuditRow>
                url={auditIndex()}
                header={{
                    title: t('admin.audit.title'),
                    description: t('admin.audit.description'),
                    actions: <SavedViewsMenu list="admin.audit.index" />,
                }}
                rows={items}
                rowKey={(row) => row.id}
                pagination={pagination}
                filters={filters}
                labels={{
                    caption: t('admin.audit.tableCaption'),
                    sort: tableSortLabels(t),
                    clearFilters: t('admin.audit.clearFilters'),
                    emptyTitle: t('admin.audit.emptyTitle'),
                    emptyDescription: t('admin.audit.emptyDescription'),
                    noResultsTitle: t('admin.audit.emptyFilteredTitle'),
                    noResultsDescription: t(
                        'admin.audit.emptyFilteredDescription',
                    ),
                    errorTitle: t('admin.audit.errorTitle'),
                    errorRetry: t('admin.audit.errorRetry'),
                    previousPage: t('admin.audit.previousPage'),
                    nextPage: t('admin.audit.nextPage'),
                    paginationSummary: (range) =>
                        t('admin.audit.paginationSummary', range),
                }}
                filterFields={[
                    {
                        name: 'action',
                        label: t('admin.audit.filterActionLabel'),
                        defaultValue: NO_FILTER,
                        options: [
                            {
                                value: NO_FILTER,
                                label: t('admin.audit.filterAll'),
                            },
                            ...actions.map((action) => ({
                                value: action,
                                label: actionLabel(action),
                            })),
                        ],
                    },
                    {
                        name: 'subject_type',
                        label: t('admin.audit.filterSubjectTypeLabel'),
                        defaultValue: NO_FILTER,
                        options: [
                            {
                                value: NO_FILTER,
                                label: t('admin.audit.filterAny'),
                            },
                            ...subjectTypes.map((type) => ({
                                value: type,
                                label: subjectTypeLabel(type),
                            })),
                        ],
                    },
                    {
                        name: 'actor',
                        label: t('admin.audit.filterActorLabel'),
                        defaultValue: NO_FILTER,
                        options: [
                            {
                                value: NO_FILTER,
                                label: t('admin.audit.filterAny'),
                            },
                            ...actors.map((actor) => ({
                                value: String(actor.id),
                                label: actor.name,
                            })),
                        ],
                    },
                    linkedFilter(
                        'subject_id',
                        t('admin.audit.filterSubjectIdLabel'),
                    ),
                    linkedFilter('from', t('admin.audit.filterFromLabel')),
                    linkedFilter('to', t('admin.audit.filterToLabel')),
                ]}
                columns={[
                    {
                        key: 'created_at',
                        priority: 'secondary',
                        label: t('admin.audit.columnDate'),
                        sortable: true,
                        render: (row) =>
                            row.createdAt
                                ? formatDate(row.createdAt, {
                                      dateStyle: 'medium',
                                      timeStyle: 'short',
                                  })
                                : '—',
                    },
                    {
                        key: 'actor',
                        priority: 'secondary',
                        label: t('admin.audit.columnActor'),
                        render: (row) =>
                            row.actorName ?? t('admin.audit.system'),
                    },
                    {
                        key: 'action',
                        priority: 'primary',
                        label: t('admin.audit.columnAction'),
                        render: (row) => actionLabel(row.action),
                    },
                    {
                        key: 'subject',
                        priority: 'secondary',
                        label: t('admin.audit.columnSubject'),
                        render: (row) =>
                            row.subjectUrl ? (
                                <Link href={row.subjectUrl}>
                                    {subjectLabel(row)}
                                </Link>
                            ) : (
                                subjectLabel(row)
                            ),
                    },
                    {
                        key: 'changes',
                        priority: 'optional',
                        label: t('admin.audit.columnChanges'),
                        render: (row) =>
                            row.changedFields.length > 0 ? (
                                <Text as="span">
                                    {row.changedFields
                                        .map((field) =>
                                            auditFieldLabel(t, field),
                                        )
                                        .join(', ')}
                                </Text>
                            ) : (
                                t('admin.audit.noChanges')
                            ),
                    },
                ]}
            />
        </>
    );
}

AdminAuditIndex.layout = {
    breadcrumbs: [
        {
            title: 'admin.dashboard',
            href: adminIndex(),
        },
        {
            title: 'admin.audit.title',
            href: auditIndex(),
        },
    ],
};
