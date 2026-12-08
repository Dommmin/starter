import { Head, usePage } from '@inertiajs/react';
import {
    Badge,
    Button,
    DataTable,
    EmptyState,
    Link,
    PageHeader,
    Stack,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { index as adminIndex } from '@/routes/admin';
import { create, edit, index } from '@/routes/admin/article-ctas';

type IndexProps = App.Data.Admin.ArticleCtas.ArticleCtaIndexData;
type Row = App.Data.Admin.ArticleCtas.ArticleCtaListItemData;

export default function AdminArticleCtaIndex() {
    const { items, canCreate } = usePage<IndexProps>().props;
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('admin.articleCtas.title')} />

            <Stack gap="relaxed">
                <PageHeader
                    title={t('admin.articleCtas.title')}
                    description={t('admin.articleCtas.description')}
                    actions={
                        canCreate ? (
                            <Button href={create()}>
                                {t('admin.articleCtas.create')}
                            </Button>
                        ) : undefined
                    }
                />

                <DataTable<Row>
                    caption={t('admin.articleCtas.tableCaption')}
                    rows={items}
                    rowKey={(row) => row.id}
                    emptyState={
                        <EmptyState
                            title={t('admin.articleCtas.emptyTitle')}
                            description={t(
                                'admin.articleCtas.emptyDescription',
                            )}
                        />
                    }
                    columns={[
                        {
                            key: 'title',
                            priority: 'primary',
                            header: t('admin.articleCtas.columnTitle'),
                            render: (row) => (
                                <Link href={edit(row.id)} tone="default">
                                    {row.title}
                                </Link>
                            ),
                        },
                        {
                            key: 'tags',
                            priority: 'card',
                            header: t('admin.articleCtas.columnTags'),
                            render: (row) =>
                                row.isDefault ? (
                                    <Badge>
                                        {t('admin.articleCtas.default')}
                                    </Badge>
                                ) : (
                                    row.tags.join(', ') || '—'
                                ),
                        },
                        {
                            key: 'enabled',
                            priority: 'card',
                            header: t('admin.articleCtas.columnStatus'),
                            render: (row) =>
                                row.enabled
                                    ? t('admin.articleCtas.on')
                                    : t('admin.articleCtas.off'),
                        },
                        {
                            key: 'order',
                            priority: 'card',
                            header: t('admin.articleCtas.columnOrder'),
                            render: (row) => row.sortOrder,
                        },
                    ]}
                />
            </Stack>
        </>
    );
}

AdminArticleCtaIndex.layout = {
    breadcrumbs: [
        { title: 'admin.dashboard', href: adminIndex() },
        { title: 'admin.articleCtas.title', href: index() },
    ],
};
