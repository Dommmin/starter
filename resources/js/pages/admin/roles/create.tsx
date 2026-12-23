import { Head, usePage } from '@inertiajs/react';
import { useTranslation } from '@/i18n';
import { index as adminIndex } from '@/routes/admin';
import { create, index } from '@/routes/admin/roles';
import { RoleForm } from './role-form';

export default function AdminRolesCreate() {
    const { props: editor, url } =
        usePage<App.Data.Admin.Roles.RoleEditorData>();
    const { t } = useTranslation();
    const copyFrom = new URLSearchParams(url.split('?')[1]).get('from');

    return (
        <>
            <Head title={t('admin.roles.createTitle')} />
            <RoleForm key={copyFrom} editor={editor} copyFrom={copyFrom} />
        </>
    );
}

AdminRolesCreate.layout = {
    breadcrumbs: [
        { title: 'admin.dashboard', href: adminIndex() },
        { title: 'admin.roles.title', href: index() },
        { title: 'admin.roles.createTitle', href: create() },
    ],
};
