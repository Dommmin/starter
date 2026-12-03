import { Head, usePage } from '@inertiajs/react';
import { useTranslation } from '@/i18n';
import { index as adminIndex } from '@/routes/admin';
import { create, index } from '@/routes/admin/projects';
import { ProjectForm } from './form';

export default function AdminProjectsCreate() {
    const editor = usePage<App.Data.Admin.Projects.ProjectEditorData>().props;
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('admin.projects.createTitle')} />
            <ProjectForm editor={editor} />
        </>
    );
}

AdminProjectsCreate.layout = {
    breadcrumbs: [
        { title: 'admin.dashboard', href: adminIndex() },
        { title: 'admin.projects.title', href: index() },
        { title: 'admin.projects.createTitle', href: create() },
    ],
};
