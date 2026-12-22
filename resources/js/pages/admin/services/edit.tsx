import { Head, usePage } from '@inertiajs/react';
import { ContentRevisions } from '@/components/admin/content-revisions';
import { RecordHistory } from '@/components/admin/record-history';
import { Stack } from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { index as adminIndex } from '@/routes/admin';
import { index } from '@/routes/admin/services';
import { ServiceForm } from './form';

export default function AdminServicesEdit() {
    const editor = usePage<App.Data.Admin.Services.ServiceEditorData>().props;
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('admin.services.editTitle')} />
            <Stack gap="relaxed">
                <ServiceForm key={editor.service.id} editor={editor} />
                <ContentRevisions />
                <RecordHistory />
            </Stack>
        </>
    );
}

AdminServicesEdit.layout = {
    breadcrumbs: [
        { title: 'admin.dashboard', href: adminIndex() },
        { title: 'admin.services.title', href: index() },
    ],
};
