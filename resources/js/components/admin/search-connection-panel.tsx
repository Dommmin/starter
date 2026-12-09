import { router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import {
    Button,
    ConfirmDialog,
    FormActions,
    Heading,
    NumberedList,
    Stack,
    Surface,
    Text,
    TextareaField,
    TextField,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { destroy, update } from '@/routes/admin/search-stats/connection';

export type SearchConnectionPanelProps = {
    connection: App.Data.Admin.Search.SearchConnectionData;
};

/**
 * Search Console connection for administrators. The key file is write-only:
 * it is never sent back. Saving and removing ask for the password (423
 * handled globally by PasswordConfirmationModal).
 */
export function SearchConnectionPanel({
    connection,
}: SearchConnectionPanelProps) {
    const { t } = useTranslation();
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [isRemoving, setIsRemoving] = useState(false);
    const form = useForm({
        site_url: connection.siteUrl ?? connection.suggestedSiteUrl,
        service_account: '',
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.submit(update(), {
            preserveScroll: true,
            onSuccess: () => form.reset('service_account'),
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
                        {t('admin.searchStats.connectionTitle')}
                    </Heading>
                    {connection.clientEmail && (
                        <Text variant="caption" tone="muted">
                            {t('admin.searchStats.connectedAs', {
                                email: connection.clientEmail,
                            })}
                        </Text>
                    )}
                </Stack>
                <NumberedList
                    size="compact"
                    items={['account', 'keyFile', 'grant', 'paste'].map(
                        (step) => ({
                            id: step,
                            description: t(`admin.searchStats.steps.${step}`),
                        }),
                    )}
                />
                <form onSubmit={submit} noValidate>
                    <Stack gap="default">
                        <TextField
                            name="site_url"
                            label={t('admin.searchStats.siteUrl')}
                            value={form.data.site_url}
                            onChange={(value) =>
                                form.setData('site_url', value)
                            }
                            description={t('admin.searchStats.siteUrlHint', {
                                example: connection.suggestedSiteUrl,
                            })}
                            error={form.errors.site_url}
                            required
                            autoComplete="off"
                        />
                        <TextareaField
                            name="service_account"
                            label={t('admin.searchStats.key')}
                            value={form.data.service_account}
                            onChange={(value) =>
                                form.setData('service_account', value)
                            }
                            description={
                                connection.connected
                                    ? t('admin.searchStats.keyKeepHint')
                                    : t('admin.searchStats.keyHint')
                            }
                            error={form.errors.service_account}
                            required={!connection.connected}
                            rows={5}
                        />
                        <FormActions
                            align={connection.connected ? 'between' : 'end'}
                        >
                            {connection.connected && (
                                <Button
                                    variant="outline"
                                    onClick={() => setConfirmOpen(true)}
                                >
                                    {t('admin.searchStats.remove')}
                                </Button>
                            )}
                            <Button
                                type="submit"
                                isPending={form.processing}
                                disabled={form.processing}
                            >
                                {t('admin.searchStats.save')}
                            </Button>
                        </FormActions>
                    </Stack>
                </form>
            </Stack>

            <ConfirmDialog
                open={confirmOpen}
                onOpenChange={setConfirmOpen}
                title={t('admin.searchStats.removeTitle')}
                description={t('admin.searchStats.removeDescription')}
                confirmLabel={t('admin.searchStats.remove')}
                cancelLabel={t('admin.ai.cancel')}
                closeLabel={t('admin.ai.close')}
                onConfirm={remove}
                tone="destructive"
                isPending={isRemoving}
            />
        </Surface>
    );
}
