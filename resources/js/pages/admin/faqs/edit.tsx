import { Head, usePage } from '@inertiajs/react';
import { ContentRevisions } from '@/components/admin/content-revisions';
import { RecordHistory } from '@/components/admin/record-history';
import { Stack } from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { index as adminIndex } from '@/routes/admin';
import { index } from '@/routes/admin/faqs';
import { FaqForm } from './form';

export default function AdminFaqsEdit() {
    const editor = usePage<App.Data.Admin.Faqs.FaqEditorData>().props;
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('admin.faqs.editTitle')} />
            <Stack gap="relaxed">
                <FaqForm key={editor.faq.id} editor={editor} />
                <ContentRevisions />
                <RecordHistory />
            </Stack>
        </>
    );
}

AdminFaqsEdit.layout = {
    breadcrumbs: [
        { title: 'admin.dashboard', href: adminIndex() },
        { title: 'admin.faqs.title', href: index() },
    ],
};
