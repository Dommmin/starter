import { router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import {
    Button,
    ConfirmDialog,
    DisclosureCard,
    FormActions,
    PasswordField,
    Stack,
    Text,
    TextField,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { destroy, test, update } from '@/routes/admin/system/sms';

type SmsSettingsValues = {
    api_token: string;
    sender_name: string;
};

export type SmsSettingsPanelProps = {
    sms: App.Data.Admin.System.SmsSettingsData;
};

/**
 * SMSAPI access of the System page. The token is write-only: it is never sent
 * back, the panel only says whether one is stored. Saving, removing and the
 * test message ask for the password (423 handled globally by
 * PasswordConfirmationModal).
 */
export function SmsSettingsPanel({ sms }: SmsSettingsPanelProps) {
    const { t } = useTranslation();
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [isRemoving, setIsRemoving] = useState(false);
    const form = useForm<SmsSettingsValues>({
        api_token: '',
        sender_name: sms.senderName ?? '',
    });
    const testForm = useForm<{ phone: string }>({ phone: '' });
    const stored = sms.hasToken || sms.senderName !== null;

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.submit(update(), {
            preserveScroll: true,
            onSuccess: () => form.reset('api_token'),
        });
    }

    function sendTest(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        testForm.submit(test(), { preserveScroll: true });
    }

    function remove() {
        router.delete(destroy.url(), {
            preserveScroll: true,
            onStart: () => setIsRemoving(true),
            onSuccess: () => form.setData('sender_name', ''),
            onFinish: () => {
                setIsRemoving(false);
                setConfirmOpen(false);
            },
        });
    }

    return (
        <DisclosureCard
            title={t('admin.sms.title')}
            description={
                sms.hasToken
                    ? t('admin.sms.statusOn')
                    : t('admin.sms.statusOff')
            }
        >
            <Text variant="caption" tone="muted">
                {t('admin.sms.description')}
            </Text>
            {!sms.live && (
                <Text variant="caption" tone="muted">
                    {t('admin.sms.captured')}
                </Text>
            )}

            <form onSubmit={submit} noValidate>
                <Stack gap="default">
                    {sms.canUpdate && (
                        <PasswordField
                            name="api_token"
                            label={t('admin.sms.token')}
                            value={form.data.api_token}
                            onChange={(value) =>
                                form.setData('api_token', value)
                            }
                            description={
                                sms.hasToken
                                    ? t('admin.sms.tokenHint')
                                    : t('admin.sms.tokenRequiredHint')
                            }
                            error={form.errors.api_token}
                            required={!sms.hasToken}
                            autoComplete="off"
                            showPasswordLabel={t('auth.passwordField.show')}
                            hidePasswordLabel={t('auth.passwordField.hide')}
                        />
                    )}
                    <TextField
                        name="sender_name"
                        label={t('admin.sms.sender')}
                        value={form.data.sender_name}
                        onChange={(value) => form.setData('sender_name', value)}
                        description={t('admin.sms.senderHint')}
                        error={form.errors.sender_name}
                        readOnly={!sms.canUpdate}
                        autoComplete="off"
                    />
                    {sms.canUpdate && (
                        <FormActions align={stored ? 'between' : 'end'}>
                            {stored && (
                                <Button
                                    variant="outline"
                                    onClick={() => setConfirmOpen(true)}
                                >
                                    {t('admin.sms.remove')}
                                </Button>
                            )}
                            <Button
                                type="submit"
                                isPending={form.processing}
                                disabled={form.processing}
                            >
                                {t('admin.sms.save')}
                            </Button>
                        </FormActions>
                    )}
                </Stack>
            </form>

            {sms.canUpdate && (
                <form onSubmit={sendTest} noValidate>
                    <Stack gap="default">
                        <TextField
                            name="phone"
                            label={t('admin.sms.testPhone')}
                            value={testForm.data.phone}
                            onChange={(value) =>
                                testForm.setData('phone', value)
                            }
                            description={t('admin.sms.testPhoneHint')}
                            error={testForm.errors.phone}
                            autoComplete="off"
                        />
                        <FormActions align="end">
                            <Button
                                type="submit"
                                variant="outline"
                                isPending={testForm.processing}
                                disabled={
                                    testForm.processing ||
                                    (sms.live && !sms.hasToken)
                                }
                            >
                                {t('admin.sms.testSend')}
                            </Button>
                        </FormActions>
                    </Stack>
                </form>
            )}

            <ConfirmDialog
                open={confirmOpen}
                onOpenChange={setConfirmOpen}
                title={t('admin.sms.removeTitle')}
                description={t('admin.sms.removeDescription')}
                confirmLabel={t('admin.sms.removeConfirm')}
                cancelLabel={t('admin.sms.cancel')}
                closeLabel={t('admin.sms.close')}
                onConfirm={remove}
                tone="destructive"
                isPending={isRemoving}
            />
        </DisclosureCard>
    );
}
