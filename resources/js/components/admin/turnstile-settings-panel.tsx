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
    PasswordField,
    Stack,
    Surface,
    Text,
    TextField,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { destroy, update } from '@/routes/admin/system/turnstile';

type TurnstileSettingsValues = {
    site_key: string;
    secret_key: string;
};

export type TurnstileSettingsPanelProps = {
    turnstile: App.Data.Admin.System.TurnstileSettingsData;
};

/**
 * Cloudflare Turnstile keys of the System page. The secret key is
 * write-only: it is never sent back, the panel only says whether one is
 * stored. Both keys on = the public forms ask for the challenge. Saving and
 * removing ask for the password (423 handled globally by
 * PasswordConfirmationModal).
 */
export function TurnstileSettingsPanel({
    turnstile,
}: TurnstileSettingsPanelProps) {
    const { t } = useTranslation();
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [isRemoving, setIsRemoving] = useState(false);
    const form = useForm<TurnstileSettingsValues>({
        site_key: turnstile.siteKey ?? '',
        secret_key: '',
    });
    const stored = turnstile.siteKey !== null || turnstile.hasSecret;

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.submit(update(), {
            preserveScroll: true,
            onSuccess: () => form.reset('secret_key'),
        });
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
                        {t('admin.turnstile.title')}
                    </Heading>
                    <Text variant="caption" tone="muted">
                        {t('admin.turnstile.description')}
                    </Text>
                    <Inline gap="tight">
                        <Badge tone={turnstile.enabled ? 'success' : 'neutral'}>
                            <Inline gap="tight" align="center">
                                <Icon
                                    icon={
                                        turnstile.enabled
                                            ? CheckCircle2
                                            : AlertTriangle
                                    }
                                    size="sm"
                                />
                                {turnstile.enabled
                                    ? t('admin.turnstile.statusOn')
                                    : t('admin.turnstile.statusOff')}
                            </Inline>
                        </Badge>
                    </Inline>
                </Stack>

                <form onSubmit={submit} noValidate>
                    <Stack gap="default">
                        <TextField
                            name="site_key"
                            label={t('admin.turnstile.siteKey')}
                            value={form.data.site_key}
                            onChange={(value) =>
                                form.setData('site_key', value)
                            }
                            description={t('admin.turnstile.siteKeyHint')}
                            error={form.errors.site_key}
                            required
                            autoComplete="off"
                        />
                        <PasswordField
                            name="secret_key"
                            label={t('admin.turnstile.secretKey')}
                            value={form.data.secret_key}
                            onChange={(value) =>
                                form.setData('secret_key', value)
                            }
                            description={
                                turnstile.hasSecret
                                    ? t('admin.turnstile.secretKeyHint')
                                    : t('admin.turnstile.secretKeyRequiredHint')
                            }
                            error={form.errors.secret_key}
                            required={!turnstile.hasSecret}
                            autoComplete="off"
                            showPasswordLabel={t('auth.passwordField.show')}
                            hidePasswordLabel={t('auth.passwordField.hide')}
                        />
                        <FormActions align={stored ? 'between' : 'end'}>
                            {stored && (
                                <Button
                                    variant="outline"
                                    onClick={() => setConfirmOpen(true)}
                                >
                                    {t('admin.turnstile.remove')}
                                </Button>
                            )}
                            <Button
                                type="submit"
                                isPending={form.processing}
                                disabled={form.processing}
                            >
                                {t('admin.turnstile.save')}
                            </Button>
                        </FormActions>
                    </Stack>
                </form>
            </Stack>

            <ConfirmDialog
                open={confirmOpen}
                onOpenChange={setConfirmOpen}
                title={t('admin.turnstile.removeTitle')}
                description={t('admin.turnstile.removeDescription')}
                confirmLabel={t('admin.turnstile.removeConfirm')}
                cancelLabel={t('admin.turnstile.cancel')}
                closeLabel={t('admin.turnstile.close')}
                onConfirm={remove}
                tone="destructive"
                isPending={isRemoving}
            />
        </Surface>
    );
}
