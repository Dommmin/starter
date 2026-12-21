import { Head, usePage } from '@inertiajs/react';
import {
    Button,
    DataTable,
    EmptyState,
    Link,
    PageHeader,
    Stack,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { index as adminIndex } from '@/routes/admin';
import { create, edit, index } from '@/routes/admin/lead-magnets';

type IndexProps = App.Data.Admin.LeadMagnetIndexData;
type Row = App.Data.Admin.LeadMagnetListItemData;

export default function AdminLeadMagnetIndex() {
    const { items, canCreate } = usePage<IndexProps>().props;
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('admin.leadMagnets.title')} />

            <Stack gap="relaxed">
                <PageHeader
                    title={t('admin.leadMagnets.title')}
                    description={t('admin.leadMagnets.description')}
                    actions={
                        canCreate ? (
                            <Button href={create()}>
                                {t('admin.leadMagnets.create')}
                            </Button>
                        ) : undefined
                    }
                />

                <DataTable<Row>
                    caption={t('admin.leadMagnets.tableCaption')}
                    rows={items}
                    rowKey={(row) => row.id}
                    emptyState={
                        <EmptyState
                            title={t('admin.leadMagnets.emptyTitle')}
                            description={t(
                                'admin.leadMagnets.emptyDescription',
                            )}
                        />
                    }
                    columns={[
                        {
                            key: 'title',
                            priority: 'primary',
                            header: t('admin.leadMagnets.columnTitle'),
                            render: (row) => (
                                <Link href={edit(row.id)} tone="default">
                                    {row.title}
                                </Link>
                            ),
                        },
                        {
                            key: 'slug',
                            priority: 'card',
                            header: t('admin.leadMagnets.columnSlug'),
                            render: (row) => row.slug,
                        },
                        {
                            key: 'enabled',
                            priority: 'card',
                            header: t('admin.leadMagnets.columnStatus'),
                            render: (row) =>
                                row.enabled
                                    ? t('admin.leadMagnets.on')
                                    : t('admin.leadMagnets.off'),
                        },
                        {
                            key: 'requests',
                            priority: 'card',
                            align: 'end',
                            header: t('admin.leadMagnets.columnRequests'),
                            render: (row) => row.requests,
                        },
                        {
                            key: 'confirmed',
                            priority: 'card',
                            align: 'end',
                            header: t('admin.leadMagnets.columnConfirmed'),
                            render: (row) => row.confirmed,
                        },
                        {
                            key: 'downloads',
                            priority: 'card',
                            align: 'end',
                            header: t('admin.leadMagnets.columnDownloads'),
                            render: (row) => row.downloads,
                        },
                    ]}
                />
            </Stack>
        </>
    );
}

AdminLeadMagnetIndex.layout = {
    breadcrumbs: [
        { title: 'admin.dashboard', href: adminIndex() },
        { title: 'admin.leadMagnets.title', href: index() },
    ],
};
