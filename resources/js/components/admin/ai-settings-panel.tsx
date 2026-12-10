import { router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import {
    Alert,
    Button,
    ConfirmDialog,
    DisclosureCard,
    FormActions,
    PasswordField,
    SelectField,
    Stack,
    Text,
    TextField,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { destroy, update } from '@/routes/admin/system/ai';

type AiSettingsValues = {
    provider: App.Enums.AiProvider;
    model: string;
    url: string;
    region: string;
    api_key: string;
};

export type AiSettingsPanelProps = {
    ai: App.Data.Admin.System.AiSettingsData;
};

/**
 * AI provider, model and API key of the System page; the server says which
 * fields each provider asks for. The key is write-only: it is never sent
 * back, the panel shows only where the settings come from (panel, server
 * configuration or none). Saving and removing ask for the password (423
 * handled globally by PasswordConfirmationModal).
 */
export function AiSettingsPanel({ ai }: AiSettingsPanelProps) {
    const { t } = useTranslation();
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [isRemoving, setIsRemoving] = useState(false);
    const form = useForm<AiSettingsValues>({
        provider: ai.provider ?? 'anthropic',
        model: ai.model ?? '',
        url: ai.url ?? '',
        region: ai.region ?? '',
        api_key: '',
    });
    const option = ai.providers.find(
        (item) => item.value === form.data.provider,
    );
    // The stored key stays only with the same provider at the same address.
    const keepsKey =
        ai.hasPanelKey &&
        form.data.provider === ai.provider &&
        (!option?.usesUrl || form.data.url === (ai.url ?? ''));
    const keyRequired = Boolean(option?.requiresKey) && !keepsKey;
    const status = ai.hasPanelSettings
        ? t('admin.ai.statusPanel')
        : ai.environmentConfigured
          ? t('admin.ai.statusEnvironment')
          : t('admin.ai.statusMissing');

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.submit(update(), {
            preserveScroll: true,
            onSuccess: () => form.reset('api_key'),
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
        <DisclosureCard title={t('admin.ai.title')} description={status}>
            <Text variant="caption" tone="muted">
                {t('admin.ai.description')}
            </Text>

            {!ai.assistantEnabled && (
                <Alert title={t('admin.ai.assistantDisabled')} />
            )}

            <form onSubmit={submit} noValidate>
                <Stack gap="default">
                    <SelectField
                        name="provider"
                        label={t('admin.ai.provider')}
                        value={form.data.provider}
                        onChange={(value) => {
                            const provider = ai.providers.find(
                                (item) => item.value === value,
                            )?.value;

                            if (!provider) {
                                return;
                            }

                            // A model, address or key of one provider
                            // never carries over to another.
                            const stored = provider === ai.provider;
                            form.setData({
                                provider,
                                model: stored ? (ai.model ?? '') : '',
                                url: stored ? (ai.url ?? '') : '',
                                region: stored ? (ai.region ?? '') : '',
                                api_key: '',
                            });
                        }}
                        options={ai.providers.map(({ value }) => ({
                            value,
                            label: t(`admin.ai.providers.${value}`),
                        }))}
                        error={form.errors.provider}
                        required
                    />
                    <TextField
                        name="model"
                        label={t('admin.ai.model')}
                        value={form.data.model}
                        onChange={(value) => form.setData('model', value)}
                        description={
                            form.data.provider === 'azure'
                                ? t('admin.ai.azureModelHint')
                                : option?.requiresModel
                                  ? t('admin.ai.modelRequiredHint')
                                  : t('admin.ai.modelHint')
                        }
                        error={form.errors.model}
                        required={option?.requiresModel}
                        autoComplete="off"
                    />
                    {option?.usesUrl && (
                        <TextField
                            name="url"
                            type="url"
                            label={t('admin.ai.url')}
                            value={form.data.url}
                            onChange={(value) => form.setData('url', value)}
                            description={t('admin.ai.urlHint')}
                            error={form.errors.url}
                            required
                            autoComplete="off"
                        />
                    )}
                    {option?.usesRegion && (
                        <TextField
                            name="region"
                            label={t('admin.ai.region')}
                            value={form.data.region}
                            onChange={(value) => form.setData('region', value)}
                            description={t('admin.ai.regionHint')}
                            error={form.errors.region}
                            required
                            autoComplete="off"
                        />
                    )}
                    <PasswordField
                        name="api_key"
                        label={t('admin.ai.apiKey')}
                        value={form.data.api_key}
                        onChange={(value) => form.setData('api_key', value)}
                        description={
                            keyRequired
                                ? t('admin.ai.apiKeyRequiredHint')
                                : option?.requiresKey
                                  ? t('admin.ai.apiKeyHint')
                                  : t('admin.ai.apiKeyOptionalHint')
                        }
                        error={form.errors.api_key}
                        required={keyRequired}
                        autoComplete="off"
                        showPasswordLabel={t('auth.passwordField.show')}
                        hidePasswordLabel={t('auth.passwordField.hide')}
                    />
                    <FormActions align={ai.provider ? 'between' : 'end'}>
                        {ai.provider && (
                            <Button
                                variant="outline"
                                onClick={() => setConfirmOpen(true)}
                            >
                                {t('admin.ai.remove')}
                            </Button>
                        )}
                        <Button
                            type="submit"
                            isPending={form.processing}
                            disabled={form.processing}
                        >
                            {t('admin.ai.save')}
                        </Button>
                    </FormActions>
                </Stack>
            </form>

            <ConfirmDialog
                open={confirmOpen}
                onOpenChange={setConfirmOpen}
                title={t('admin.ai.removeTitle')}
                description={t('admin.ai.removeDescription')}
                confirmLabel={t('admin.ai.removeConfirm')}
                cancelLabel={t('admin.ai.cancel')}
                closeLabel={t('admin.ai.close')}
                onConfirm={remove}
                tone="destructive"
                isPending={isRemoving}
            />
        </DisclosureCard>
    );
}
