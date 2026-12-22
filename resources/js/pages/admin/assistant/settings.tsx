import { Head, usePage } from '@inertiajs/react';
import { AiSettingsPanel } from '@/components/admin/ai-settings-panel';
import { Link, PageHeader, Stack } from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { chat, settings } from '@/routes/admin/assistant';

type AiSettingsPageProps = {
    ai: App.Data.Admin.System.AiSettingsData;
    openRouterModels?: App.Data.Admin.System.OpenRouterModelData[];
    auth: { can: { useAssistantChat: boolean } };
};

/** The AI page: providers, their keys and the model in use. */
export default function AiSettings() {
    const { ai, openRouterModels, auth } = usePage<AiSettingsPageProps>().props;
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('admin.ai.pageTitle')} />
            <Stack gap="relaxed">
                <PageHeader
                    density="compact"
                    title={t('admin.ai.pageTitle')}
                    description={t('admin.ai.pageDescription')}
                    actions={
                        auth.can.useAssistantChat && (
                            <Link href={chat()}>{t('admin.ai.openChat')}</Link>
                        )
                    }
                />
                <AiSettingsPanel ai={ai} openRouterModels={openRouterModels} />
            </Stack>
        </>
    );
}

AiSettings.layout = {
    breadcrumbs: [{ title: 'admin.ai.pageTitle', href: settings() }],
};
