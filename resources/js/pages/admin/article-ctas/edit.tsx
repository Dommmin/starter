import { Head, usePage } from '@inertiajs/react';
import { RecordHistory } from '@/components/admin/record-history';
import { Stack } from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { index as adminIndex } from '@/routes/admin';
import { index } from '@/routes/admin/article-ctas';
import { ArticleCtaEditor } from './form';

export default function AdminArticleCtaEdit() {
    const editor =
        usePage<App.Data.Admin.ArticleCtas.ArticleCtaEditorData>().props;
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('admin.articleCtas.editTitle')} />
            <Stack gap="relaxed">
                <ArticleCtaEditor key={editor.cta.id} editor={editor} />
                <RecordHistory />
            </Stack>
        </>
    );
}

AdminArticleCtaEdit.layout = {
    breadcrumbs: [
        { title: 'admin.dashboard', href: adminIndex() },
        { title: 'admin.articleCtas.title', href: index() },
    ],
};
