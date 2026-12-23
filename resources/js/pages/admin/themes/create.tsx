import { Head, usePage } from '@inertiajs/react';
import { PageHeader } from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { index as adminIndex } from '@/routes/admin';
import { create, index } from '@/routes/admin/themes';

export default function AdminThemesCreate() {
    const { source } = usePage<App.Data.Admin.Themes.ThemeEditorData>().props;
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('admin.themes.createTitle')} />
            <PageHeader
                title={t('admin.themes.createTitle')}
                description={source?.name}
            />
        </>
    );
}

AdminThemesCreate.layout = {
    breadcrumbs: [
        { title: 'admin.dashboard', href: adminIndex() },
        { title: 'admin.themes.navLabel', href: index() },
        { title: 'admin.themes.createTitle', href: create() },
    ],
};
