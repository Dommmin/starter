import { Head, usePage } from '@inertiajs/react';
import { RecordHistory } from '@/components/admin/record-history';
import { Stack } from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { index as adminIndex } from '@/routes/admin';
import { index } from '@/routes/admin/article-series';
import { ArticleSeriesEditor } from './form';

export default function AdminArticleSeriesEdit() {
    const editor =
        usePage<App.Data.Admin.ArticleSeries.ArticleSeriesEditorData>().props;
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('admin.articleSeries.editTitle')} />
            <Stack gap="relaxed">
                <ArticleSeriesEditor key={editor.series.id} editor={editor} />
                <RecordHistory />
            </Stack>
        </>
    );
}

AdminArticleSeriesEdit.layout = {
    breadcrumbs: [
        { title: 'admin.dashboard', href: adminIndex() },
        { title: 'admin.articleSeries.title', href: index() },
    ],
};
