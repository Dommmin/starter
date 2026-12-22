import { Head, usePage } from '@inertiajs/react';
import { useTranslation } from '@/i18n';
import { index as adminIndex } from '@/routes/admin';
import { create, index } from '@/routes/admin/lead-magnets';
import { LeadMagnetEditor } from './form';

export default function AdminLeadMagnetCreate() {
    const editor = usePage<App.Data.Admin.LeadMagnetEditorData>().props;
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('admin.leadMagnets.createTitle')} />
            <LeadMagnetEditor editor={editor} />
        </>
    );
}

AdminLeadMagnetCreate.layout = {
    breadcrumbs: [
        { title: 'admin.dashboard', href: adminIndex() },
        { title: 'admin.leadMagnets.title', href: index() },
        { title: 'admin.leadMagnets.createTitle', href: create() },
    ],
};
