import { Head, usePage } from '@inertiajs/react';
import { ArticleNewsletterPanel } from '@/components/admin/article-newsletter-panel';
import { ContentRevisions } from '@/components/admin/content-revisions';
import { RecordHistory } from '@/components/admin/record-history';
import { SharePreviewLinks } from '@/components/admin/share-preview-links';
import { Stack } from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { index as adminIndex } from '@/routes/admin';
import { index as articlesIndex } from '@/routes/admin/articles';
import { store as send } from '@/routes/admin/articles/newsletter';
import { destroy, store } from '@/routes/admin/articles/preview-links';
import { restore, show } from '@/routes/admin/articles/revisions';
import { ArticleForm } from './article-form';

export default function AdminArticlesEdit() {
    const editor = usePage<App.Data.Admin.Articles.ArticleEditorData>().props;
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('admin.articles.editTitle')} />
            <Stack gap="relaxed">
                <ArticleForm key={editor.article.id} editor={editor} />
                <SharePreviewLinks
                    locales={Object.keys(editor.previewUrls)}
                    createUrl={store.url({
                        article: Number(editor.article.id),
                    })}
                    revokeUrl={(previewLink) =>
                        destroy.url({
                            article: Number(editor.article.id),
                            previewLink,
                        })
                    }
                />
                <ArticleNewsletterPanel
                    sendUrl={send.url({
                        article: Number(editor.article.id),
                    })}
                />
                <ContentRevisions
                    changesUrl={(revision) =>
                        show.url({
                            article: Number(editor.article.id),
                            revision,
                        })
                    }
                    restoreUrl={(revision) =>
                        restore.url({
                            article: Number(editor.article.id),
                            revision,
                        })
                    }
                />
                <RecordHistory />
            </Stack>
        </>
    );
}

AdminArticlesEdit.layout = {
    breadcrumbs: [
        { title: 'admin.dashboard', href: adminIndex() },
        { title: 'admin.articles.title', href: articlesIndex() },
    ],
};
