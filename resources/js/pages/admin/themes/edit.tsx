import { Head, usePage } from '@inertiajs/react';
import { RecordHistory } from '@/components/admin/record-history';
import { Stack } from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { index as adminIndex } from '@/routes/admin';
import { edit, index } from '@/routes/admin/themes';
import { ThemeForm } from './theme-form';

export default function AdminThemesEdit() {
    const editor = usePage<App.Data.Admin.Themes.ThemeEditorData>().props;
    const { t } = useTranslation();

    return (
        <>
            <Head title={editor.theme?.name ?? t('admin.themes.title')} />
            <Stack gap="relaxed">
                <ThemeForm key={editor.theme?.id} editor={editor} />
                <RecordHistory />
            </Stack>
        </>
    );
}

AdminThemesEdit.layout = ({
    theme,
}: App.Data.Admin.Themes.ThemeEditorData) => ({
    breadcrumbs: [
        { title: 'admin.dashboard', href: adminIndex() },
        { title: 'admin.themes.navLabel', href: index() },
        ...(theme ? [{ title: theme.name, href: edit(theme.id) }] : []),
    ],
});
