import { Head, usePage } from '@inertiajs/react';
import { useTranslation } from '@/i18n';
import { index as adminIndex } from '@/routes/admin';
import { create, index } from '@/routes/admin/article-ctas';
import { ArticleCtaEditor } from './form';

export default function AdminArticleCtaCreate() {
    const editor =
        usePage<App.Data.Admin.ArticleCtas.ArticleCtaEditorData>().props;
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('admin.articleCtas.createTitle')} />
            <ArticleCtaEditor editor={editor} />
        </>
    );
}

AdminArticleCtaCreate.layout = {
    breadcrumbs: [
        { title: 'admin.dashboard', href: adminIndex() },
        { title: 'admin.articleCtas.title', href: index() },
        { title: 'admin.articleCtas.createTitle', href: create() },
    ],
};
