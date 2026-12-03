import { Head, usePage } from '@inertiajs/react';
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
            <ServiceForm key={editor.service.id} editor={editor} />
        </>
    );
}

AdminServicesEdit.layout = {
    breadcrumbs: [
        { title: 'admin.dashboard', href: adminIndex() },
        { title: 'admin.services.title', href: index() },
    ],
};
