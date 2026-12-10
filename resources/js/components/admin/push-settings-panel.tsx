import { router, useForm } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import {
    Badge,
    Button,
    ConfirmDialog,
    FormActions,
    Heading,
    Icon,
    Inline,
    Stack,
    Surface,
    Text,
    TextField,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { destroy, update } from '@/routes/admin/system/push';

export type PushSettingsPanelProps = {
    push: App.Data.Admin.System.PushSettingsData;
};

/**
 * Browser push switch of the System page. Enabling generates the keys on the
 * server; switching off forgets every subscribed device. Both ask for the
 * password (423 handled globally by PasswordConfirmationModal).
 */
export function PushSettingsPanel({ push }: PushSettingsPanelProps) {
    const { t } = useTranslation();
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [isRemoving, setIsRemoving] = useState(false);
    const form = useForm({ contact_email: push.contactEmail ?? '' });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.submit(update(), { preserveScroll: true });
    }

    function remove() {
        router.delete(destroy.url(), {
            preserveScroll: true,
            onStart: () => setIsRemoving(true),
            onFinish: () => {
                setIsRemoving(false);
                setConfirmOpen(false);
            },
        });
    }

    return (
        <Surface tone="default" padding="default" radius="default" border>
            <Stack gap="default">
                <Stack gap="tight">
                    <Heading level={2} variant="group">
                        {t('admin.push.title')}
                    </Heading>
                    <Text variant="caption" tone="muted">
                        {t('admin.push.description')}
                    </Text>
                    <Inline gap="tight">
                        <Badge tone={push.enabled ? 'success' : 'neutral'}>
                            <Inline gap="tight" align="center">
                                <Icon
                                    icon={
                                        push.enabled
                                            ? CheckCircle2
                                            : AlertTriangle
                                    }
                                    size="sm"
                                />
                                {push.enabled
                                    ? t('admin.push.statusOn')
                                    : t('admin.push.statusOff')}
                            </Inline>
                        </Badge>
                    </Inline>
                    {push.enabled && (
                        <Text variant="caption" tone="muted">
                            {t('admin.push.devices', {
                                count: String(push.devices),
                            })}
                        </Text>
                    )}
                </Stack>

                <form onSubmit={submit} noValidate>
                    <Stack gap="default">
                        <TextField
                            name="contact_email"
                            type="email"
                            label={t('admin.push.contactEmail')}
                            value={form.data.contact_email}
                            onChange={(value) =>
                                form.setData('contact_email', value)
                            }
                            description={t('admin.push.contactEmailHint')}
                            error={form.errors.contact_email}
                            required
                            autoComplete="email"
                        />
                        <FormActions align={push.enabled ? 'between' : 'end'}>
                            {push.enabled && (
                                <Button
                                    variant="outline"
                                    onClick={() => setConfirmOpen(true)}
                                >
                                    {t('admin.push.remove')}
                                </Button>
                            )}
                            <Button
                                type="submit"
                                isPending={form.processing}
                                disabled={form.processing}
                            >
                                {push.enabled
                                    ? t('admin.push.save')
                                    : t('admin.push.enable')}
                            </Button>
                        </FormActions>
                    </Stack>
                </form>
            </Stack>

            <ConfirmDialog
                open={confirmOpen}
                onOpenChange={setConfirmOpen}
                title={t('admin.push.removeTitle')}
                description={t('admin.push.removeDescription')}
                confirmLabel={t('admin.push.removeConfirm')}
                cancelLabel={t('admin.push.cancel')}
                closeLabel={t('admin.push.close')}
                onConfirm={remove}
                tone="destructive"
                isPending={isRemoving}
            />
        </Surface>
    );
}
