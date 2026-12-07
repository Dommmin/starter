import { Head, usePage } from '@inertiajs/react';
import { useTranslation } from '@/i18n';
import { index as adminIndex } from '@/routes/admin';
import { index } from '@/routes/admin/projects';
import { ProjectForm } from './form';

export default function AdminProjectsEdit() {
    const editor = usePage<App.Data.Admin.Projects.ProjectEditorData>().props;
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('admin.projects.editTitle')} />
            <ProjectForm key={editor.project.id} editor={editor} />
        </>
    );
}

AdminProjectsEdit.layout = {
    breadcrumbs: [
        { title: 'admin.dashboard', href: adminIndex() },
        { title: 'admin.projects.title', href: index() },
    ],
};
