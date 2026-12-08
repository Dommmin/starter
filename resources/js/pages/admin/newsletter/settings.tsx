import { Head, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import {
    Button,
    FormActions,
    PageHeader,
    PasswordField,
    SelectField,
    Stack,
    Surface,
    TextField,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { index as adminIndex } from '@/routes/admin';
import { index as newsletterIndex } from '@/routes/admin/newsletter';
import { edit, update } from '@/routes/admin/newsletter/settings';

type SettingsProps = {
    hasApiKey: boolean;
    hasWebhookSecret: boolean;
    groupId: string | null;
    leadMagnetId: number | null;
    files: { id: number; name: string }[];
    webhookUrl: string;
};

/** Radix Select has no empty value, so "no file" needs its own. */
const NO_FILE = 'none';

/**
 * MailerLite access and the welcome file. The secrets are write-only; saving
 * asks for the password (423 handled by PasswordConfirmationModal).
 */
export default function AdminNewsletterSettings() {
    const props = usePage<SettingsProps>().props;
    const { t } = useTranslation();
    const form = useForm({
        mailerlite_api_key: '',
        mailerlite_webhook_secret: '',
        mailerlite_group_id: props.groupId ?? '',
        lead_magnet_media_id: props.leadMagnetId
            ? String(props.leadMagnetId)
            : NO_FILE,
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            lead_magnet_media_id:
                data.lead_magnet_media_id === NO_FILE
                    ? null
                    : Number(data.lead_magnet_media_id),
        }));
        form.submit(update(), {
            preserveScroll: true,
            onSuccess: () =>
                form.reset('mailerlite_api_key', 'mailerlite_webhook_secret'),
        });
    }

    const secretHint = (isSet: boolean) =>
        isSet
            ? t('admin.newsletter.secretKept')
            : t('admin.newsletter.secretMissing');

    return (
        <>
            <Head title={t('admin.newsletter.settingsTitle')} />
            <Stack gap="relaxed">
                <PageHeader
                    density="compact"
                    title={t('admin.newsletter.settingsTitle')}
                    description={t('admin.newsletter.settingsDescription')}
                />
                <Surface
                    tone="default"
                    padding="default"
                    radius="default"
                    border
                >
                    <form onSubmit={submit} noValidate>
                        <Stack gap="default">
                            <PasswordField
                                name="mailerlite_api_key"
                                label={t('admin.newsletter.apiKey')}
                                value={form.data.mailerlite_api_key}
                                onChange={(value) =>
                                    form.setData('mailerlite_api_key', value)
                                }
                                description={secretHint(props.hasApiKey)}
                                error={form.errors.mailerlite_api_key}
                                autoComplete="off"
                                showPasswordLabel={t('auth.passwordField.show')}
                                hidePasswordLabel={t('auth.passwordField.hide')}
                            />
                            <TextField
                                name="mailerlite_group_id"
                                label={t('admin.newsletter.groupId')}
                                value={form.data.mailerlite_group_id}
                                onChange={(value) =>
                                    form.setData('mailerlite_group_id', value)
                                }
                                error={form.errors.mailerlite_group_id}
                                autoComplete="off"
                            />
                            <TextField
                                name="webhook_url"
                                label={t('admin.newsletter.webhookUrl')}
                                value={props.webhookUrl}
                                readOnly
                            />
                            <PasswordField
                                name="mailerlite_webhook_secret"
                                label={t('admin.newsletter.webhookSecret')}
                                value={form.data.mailerlite_webhook_secret}
                                onChange={(value) =>
                                    form.setData(
                                        'mailerlite_webhook_secret',
                                        value,
                                    )
                                }
                                description={secretHint(props.hasWebhookSecret)}
                                error={form.errors.mailerlite_webhook_secret}
                                autoComplete="off"
                                showPasswordLabel={t('auth.passwordField.show')}
                                hidePasswordLabel={t('auth.passwordField.hide')}
                            />
                            <SelectField
                                name="lead_magnet_media_id"
                                label={t('admin.newsletter.leadMagnet')}
                                description={t(
                                    'admin.newsletter.leadMagnetHint',
                                )}
                                value={form.data.lead_magnet_media_id}
                                onChange={(value) =>
                                    form.setData('lead_magnet_media_id', value)
                                }
                                options={[
                                    {
                                        value: NO_FILE,
                                        label: t('admin.newsletter.noFile'),
                                    },
                                    ...props.files.map((file) => ({
                                        value: String(file.id),
                                        label: file.name,
                                    })),
                                ]}
                                error={form.errors.lead_magnet_media_id}
                            />
                            <FormActions align="end">
                                <Button
                                    type="submit"
                                    isPending={form.processing}
                                    disabled={form.processing}
                                >
                                    {t('admin.newsletter.save')}
                                </Button>
                            </FormActions>
                        </Stack>
                    </form>
                </Surface>
            </Stack>
        </>
    );
}

AdminNewsletterSettings.layout = {
    breadcrumbs: [
        { title: 'admin.dashboard', href: adminIndex() },
        { title: 'admin.newsletter.title', href: newsletterIndex() },
        { title: 'admin.newsletter.settings', href: edit() },
    ],
};
