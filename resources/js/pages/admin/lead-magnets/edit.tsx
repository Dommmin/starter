import { Head, usePage } from '@inertiajs/react';
import { RecordHistory } from '@/components/admin/record-history';
import { Stack } from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { index as adminIndex } from '@/routes/admin';
import { index } from '@/routes/admin/lead-magnets';
import { LeadMagnetEditor } from './form';

export default function AdminLeadMagnetEdit() {
    const editor = usePage<App.Data.Admin.LeadMagnetEditorData>().props;
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('admin.leadMagnets.editTitle')} />
            <Stack gap="relaxed">
                <LeadMagnetEditor key={editor.magnet.id} editor={editor} />
                <RecordHistory />
            </Stack>
        </>
    );
}

AdminLeadMagnetEdit.layout = {
    breadcrumbs: [
        { title: 'admin.dashboard', href: adminIndex() },
        { title: 'admin.leadMagnets.title', href: index() },
    ],
};
