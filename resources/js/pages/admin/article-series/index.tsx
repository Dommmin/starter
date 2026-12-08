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
import { create, edit, index } from '@/routes/admin/article-series';

type IndexProps = App.Data.Admin.ArticleSeries.ArticleSeriesIndexData;
type Row = App.Data.Admin.ArticleSeries.ArticleSeriesListItemData;

export default function AdminArticleSeriesIndex() {
    const { items, canCreate } = usePage<IndexProps>().props;
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('admin.articleSeries.title')} />

            <Stack gap="relaxed">
                <PageHeader
                    title={t('admin.articleSeries.title')}
                    description={t('admin.articleSeries.description')}
                    actions={
                        canCreate ? (
                            <Button href={create()}>
                                {t('admin.articleSeries.create')}
                            </Button>
                        ) : undefined
                    }
                />

                <DataTable<Row>
                    caption={t('admin.articleSeries.tableCaption')}
                    rows={items}
                    rowKey={(row) => row.id}
                    emptyState={
                        <EmptyState
                            title={t('admin.articleSeries.emptyTitle')}
                            description={t(
                                'admin.articleSeries.emptyDescription',
                            )}
                        />
                    }
                    columns={[
                        {
                            key: 'name',
                            priority: 'primary',
                            header: t('admin.articleSeries.columnName'),
                            render: (row) => (
                                <Link href={edit(row.id)} tone="default">
                                    {row.name}
                                </Link>
                            ),
                        },
                        {
                            key: 'articles',
                            priority: 'card',
                            header: t('admin.articleSeries.columnArticles'),
                            render: (row) => row.articlesCount,
                        },
                    ]}
                />
            </Stack>
        </>
    );
}

AdminArticleSeriesIndex.layout = {
    breadcrumbs: [
        { title: 'admin.dashboard', href: adminIndex() },
        { title: 'admin.articleSeries.title', href: index() },
    ],
};
