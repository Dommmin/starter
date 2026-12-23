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
import { create, edit, index } from '@/routes/admin/themes';

type Row = App.Data.Admin.Themes.ThemeRowData;

/** Themes of the public site: the built-in ones and the ones made here. */
export default function AdminThemesIndex() {
    const { items, can } =
        usePage<App.Data.Admin.Themes.ThemeIndexData>().props;
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('admin.themes.navLabel')} />
            <Stack gap="relaxed">
                <PageHeader
                    title={t('admin.themes.navLabel')}
                    description={t('admin.themes.listDescription')}
                    actions={
                        can.create ? (
                            <Button href={create()}>
                                {t('admin.themes.createTitle')}
                            </Button>
                        ) : undefined
                    }
                />
                <DataTable<Row>
                    caption={t('admin.themes.navLabel')}
                    rows={items}
                    rowKey={(row) => row.slug}
                    emptyState={
                        <EmptyState
                            title={t('admin.themes.navLabel')}
                            description={t('admin.themes.listDescription')}
                        />
                    }
                    columns={[
                        {
                            key: 'name',
                            priority: 'primary',
                            header: t('admin.themes.title'),
                            render: (row) =>
                                row.id === null ? (
                                    row.name
                                ) : (
                                    <Link href={edit(row.id)} tone="default">
                                        {row.name}
                                    </Link>
                                ),
                        },
                    ]}
                />
            </Stack>
        </>
    );
}

AdminThemesIndex.layout = {
    breadcrumbs: [
        { title: 'admin.dashboard', href: adminIndex() },
        { title: 'admin.themes.navLabel', href: index() },
    ],
};
