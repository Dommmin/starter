import { Head, usePage } from '@inertiajs/react';
import { RecordHistory } from '@/components/admin/record-history';
import { PageHeader, Stack } from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { index as adminIndex } from '@/routes/admin';
import { index } from '@/routes/admin/themes';

export default function AdminThemesEdit() {
    const { theme } = usePage<App.Data.Admin.Themes.ThemeEditorData>().props;
    const { t } = useTranslation();

    return (
        <>
            <Head title={theme?.name ?? t('admin.themes.title')} />
            <Stack gap="relaxed">
                <PageHeader title={theme?.name ?? t('admin.themes.title')} />
                <RecordHistory />
            </Stack>
        </>
    );
}

AdminThemesEdit.layout = {
    breadcrumbs: [
        { title: 'admin.dashboard', href: adminIndex() },
        { title: 'admin.themes.navLabel', href: index() },
    ],
};
