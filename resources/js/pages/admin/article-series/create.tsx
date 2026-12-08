import { Head, usePage } from '@inertiajs/react';
import { useTranslation } from '@/i18n';
import { index as adminIndex } from '@/routes/admin';
import { create, index } from '@/routes/admin/article-series';
import { ArticleSeriesEditor } from './form';

export default function AdminArticleSeriesCreate() {
    const editor =
        usePage<App.Data.Admin.ArticleSeries.ArticleSeriesEditorData>().props;
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('admin.articleSeries.createTitle')} />
            <ArticleSeriesEditor editor={editor} />
        </>
    );
}

AdminArticleSeriesCreate.layout = {
    breadcrumbs: [
        { title: 'admin.dashboard', href: adminIndex() },
        { title: 'admin.articleSeries.title', href: index() },
        { title: 'admin.articleSeries.createTitle', href: create() },
    ],
};
