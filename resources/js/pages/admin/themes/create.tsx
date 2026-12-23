import { Head, usePage } from '@inertiajs/react';
import { useTranslation } from '@/i18n';
import { index as adminIndex } from '@/routes/admin';
import { create, index } from '@/routes/admin/themes';
import { ThemeForm } from './theme-form';

export default function AdminThemesCreate() {
    const editor = usePage<App.Data.Admin.Themes.ThemeEditorData>().props;
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('admin.themes.createTitle')} />
            <ThemeForm key={editor.source?.slug} editor={editor} />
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
