import { Head, usePage } from '@inertiajs/react';
import { useTranslation } from '@/i18n';
import { index as adminIndex } from '@/routes/admin';
import { create, index } from '@/routes/admin/services';
import { ServiceForm } from './form';

export default function AdminServicesCreate() {
    const editor = usePage<App.Data.Admin.Services.ServiceEditorData>().props;
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('admin.services.createTitle')} />
            <ServiceForm editor={editor} />
        </>
    );
}

AdminServicesCreate.layout = {
    breadcrumbs: [
        { title: 'admin.dashboard', href: adminIndex() },
        { title: 'admin.services.title', href: index() },
        { title: 'admin.services.createTitle', href: create() },
    ],
};
