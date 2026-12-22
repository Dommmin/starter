import { Head, usePage } from '@inertiajs/react';
import { RecordHistory } from '@/components/admin/record-history';
import { Stack } from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { index as adminIndex } from '@/routes/admin';
import { index } from '@/routes/admin/roles';
import { RoleForm } from './role-form';

export default function AdminRolesEdit() {
    const editor = usePage<App.Data.Admin.Roles.RoleEditorData>().props;
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('admin.roles.title')} />
            <Stack gap="relaxed">
                <RoleForm key={editor.role?.id} editor={editor} />
                <RecordHistory />
            </Stack>
        </>
    );
}

AdminRolesEdit.layout = {
    breadcrumbs: [
        { title: 'admin.dashboard', href: adminIndex() },
        { title: 'admin.roles.title', href: index() },
    ],
};
