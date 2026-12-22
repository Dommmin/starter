import { router, useForm } from '@inertiajs/react';
import {
    useCallback,
    useEffect,
    useMemo,
    useState,
    type FormEvent,
} from 'react';
import {
    Alert,
    Badge,
    Button,
    Collapsible,
    ConfirmDialog,
    FormActions,
    Heading,
    Inline,
    PasswordField,
    SelectField,
    Stack,
    Surface,
    Text,
    TextField,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { destroy, update } from '@/routes/admin/system/ai';

type ProviderOption = App.Data.Admin.System.AiProviderOptionData;

type AiSettingsValues = {
    provider: App.Enums.AiProvider;
    model: string;
    url: string;
    region: string;
    api_key: string;
};

export type AiSettingsPanelProps = {
    ai: App.Data.Admin.System.AiSettingsData;
    /**
     * Models of the provider asked about; undefined until the form asked (an
     * optional prop), an empty list when the provider did not answer.
     */
    providerModels?: App.Data.Admin.System.AiModelListData | null;
};

function formatPrice(value: number | null): string {
    return value === null
        ? '?'
        : `$${value.toLocaleString('en-US', { maximumFractionDigits: 4 })}`;
}

/**
 * The AI providers of the AI page: a list saying what is saved for each and
 * which one is active, and the form of the chosen one. Every provider keeps
 * its own key. Keys are write-only: they are never sent back. Saving and
 * removing ask for the password (423 handled globally by
 * PasswordConfirmationModal). An account that only views sees what is saved.
 */
export function AiSettingsPanel({ ai, providerModels }: AiSettingsPanelProps) {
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
    // Every provider starts folded; only the open one has a form.
    const [openId, setOpenId] = useState<App.Enums.AiProvider | null>(null);
    const option = ai.providers.find(
        (item) => item.value === form.data.provider,
    );
    // A stored key stays only with the same provider at the same address.
    const keepsKey =
        Boolean(option?.hasKey) &&
        (!option?.usesUrl || form.data.url === (option.url ?? ''));
    const listsModels = Boolean(option?.listsModels);
    // Azure deployments and Bedrock have no list to choose from.
    const typesModel =
        form.data.provider === 'azure' || form.data.provider === 'bedrock';
    const models =
        providerModels?.provider === form.data.provider
            ? providerModels.models
            : undefined;

    const loadModels = useCallback(() => {
        router.reload({
            only: ['providerModels'],
            data: { provider: form.data.provider },
        });
    }, [form.data.provider]);
    const open = openId === form.data.provider;

    // A list is loaded only for the provider whose form is open.
    useEffect(() => {
        if (ai.canUpdate && open && listsModels && models === undefined) {
            loadModels();
        }
    }, [ai.canUpdate, open, listsModels, models, loadModels]);

    const modelOptions = useMemo(() => {
        const list = models ?? [];
        const options = list.map((model) => {
            const price =
                model.promptPerMillion === null &&
                model.completionPerMillion === null
                    ? ''
                    : ` · ${formatPrice(model.promptPerMillion)} / ${formatPrice(model.completionPerMillion)}`;

            return {
                value: model.id,
                label: `${model.recommended ? '★ ' : ''}${model.name}${price}${model.supportsTools ? '' : ` · ${t('admin.ai.noToolsSuffix')}`}`,
            };
        });

        // A model saved earlier that the list no longer has stays selectable.
        return form.data.model !== '' &&
            !list.some((model) => model.id === form.data.model)
            ? [{ value: form.data.model, label: form.data.model }, ...options]
            : options;
    }, [models, form.data.model, t]);
    const chosenModel = models?.find((model) => model.id === form.data.model);
    const priced = models?.some((model) => model.promptPerMillion !== null);
    const keyRequired = Boolean(option?.requiresKey) && !keepsKey;
    const status = ai.hasPanelSettings
        ? t('admin.ai.statusPanel')
        : ai.environmentConfigured
          ? t('admin.ai.statusEnvironment')
          : t('admin.ai.statusMissing');
    const providerName = (value: App.Enums.AiProvider) =>
        t(`admin.ai.providers.${value}`);
    // The active provider first, then the ones with saved settings.
    const rank = (item: ProviderOption) =>
        item.value === ai.provider ? 0 : item.saved ? 1 : 2;
    const providers = [...ai.providers].sort((a, b) => rank(a) - rank(b));

    function choose(item: ProviderOption) {
        setOpenId(item.value);
        // A model, address or key of one provider never carries over.
        form.setData({
            provider: item.value,
            model: item.model ?? '',
            url: item.url ?? '',
            region: item.region ?? '',
            api_key: '',
        });
        form.clearErrors();
    }

    function activate(item: ProviderOption) {
        choose(item);
        router.put(
            update.url(),
            {
                provider: item.value,
                model: item.model ?? '',
                url: item.url ?? '',
                region: item.region ?? '',
                api_key: '',
            },
            { preserveScroll: true },
        );
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.submit(update(), {
            preserveScroll: true,
            onSuccess: () => form.reset('api_key'),
        });
    }

    function remove() {
        router.delete(destroy.url(form.data.provider), {
            preserveScroll: true,
            onSuccess: () =>
                form.setData({
                    provider: form.data.provider,
                    model: '',
                    url: '',
                    region: '',
                    api_key: '',
                }),
            onStart: () => setIsRemoving(true),
            onFinish: () => {
                setIsRemoving(false);
                setConfirmOpen(false);
            },
        });
    }

    function modelField() {
        if (!ai.canUpdate) {
            return (
                <TextField
                    name="model"
                    label={t('admin.ai.model')}
                    value={form.data.model}
                    readOnly
                />
            );
        }

        if (typesModel) {
            return (
                <TextField
                    name="model"
                    label={t('admin.ai.model')}
                    value={form.data.model}
                    onChange={(value) => form.setData('model', value)}
                    description={
                        form.data.provider === 'azure'
                            ? t('admin.ai.azureModelHint')
                            : t('admin.ai.modelHint')
                    }
                    error={form.errors.model}
                    required={option?.requiresModel}
                    autoComplete="off"
                />
            );
        }

        if (!listsModels || models === undefined) {
            return (
                <>
                    <Text variant="caption" tone="muted">
                        {listsModels
                            ? t('admin.ai.modelsLoading')
                            : t('admin.ai.modelsSaveFirst')}
                    </Text>
                    {form.errors.model && <Alert title={form.errors.model} />}
                </>
            );
        }

        return (
            <>
                {modelOptions.length > 0 && (
                    <SelectField
                        name="model"
                        label={t('admin.ai.model')}
                        value={form.data.model}
                        onChange={(value) => form.setData('model', value)}
                        options={modelOptions}
                        placeholder={t('admin.ai.modelPlaceholder')}
                        description={
                            chosenModel?.recommended
                                ? t(
                                      `admin.ai.recommendations.${chosenModel.recommended}`,
                                  )
                                : priced
                                  ? t('admin.ai.modelsHint')
                                  : t('admin.ai.modelsHintNoPrices')
                        }
                        error={form.errors.model}
                    />
                )}
                {models.length === 0 && (
                    <>
                        <Alert title={t('admin.ai.modelsUnavailable')} />
                        <Inline>
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={loadModels}
                            >
                                {t('admin.ai.modelsRetry')}
                            </Button>
                        </Inline>
                    </>
                )}
                {chosenModel && !chosenModel.supportsTools && (
                    <Alert
                        title={t('admin.ai.noToolsTitle')}
                        description={t('admin.ai.noToolsDescription')}
                    />
                )}
            </>
        );
    }

    const fields = (
        <form onSubmit={submit} noValidate>
            <Stack gap="default">
                {modelField()}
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
                        readOnly={!ai.canUpdate}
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
                        readOnly={!ai.canUpdate}
                        autoComplete="off"
                    />
                )}
                {ai.canUpdate && (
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
                )}
                {ai.canUpdate && (
                    <FormActions align={option?.saved ? 'between' : 'end'}>
                        {option?.saved && (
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
                )}
            </Stack>
        </form>
    );

    return (
        <Stack gap="relaxed">
            <Surface as="section" padding="default" border>
                <Stack gap="tight">
                    <Heading level={2} variant="group">
                        {ai.hasPanelSettings && ai.provider
                            ? `${t('admin.ai.activeLabel')} ${providerName(ai.provider)}${ai.model ? ` · ${ai.model}` : ''}`
                            : status}
                    </Heading>
                    <Text variant="caption" tone="muted">
                        {t('admin.ai.description')}
                    </Text>
                    {!ai.assistantEnabled && (
                        <Alert title={t('admin.ai.assistantDisabled')} />
                    )}
                </Stack>
            </Surface>

            <Surface as="section" padding="default" border>
                <Stack gap="default">
                    <Heading level={2} variant="group">
                        {t('admin.ai.providersTitle')}
                    </Heading>
                    {providers.map((item) => {
                        const active = item.value === ai.provider;

                        return (
                            <Collapsible
                                key={item.value}
                                open={openId === item.value}
                                onOpenChange={(next) =>
                                    next ? choose(item) : setOpenId(null)
                                }
                                trigger={
                                    <Inline gap="tight" align="center" wrap>
                                        <Text variant="label">
                                            {providerName(item.value)}
                                        </Text>
                                        {active && (
                                            <Badge tone="primary">
                                                {t('admin.ai.badgeActive')}
                                            </Badge>
                                        )}
                                        {item.hasKey && (
                                            <Badge tone="success">
                                                {t('admin.ai.badgeKey')}
                                            </Badge>
                                        )}
                                    </Inline>
                                }
                            >
                                <Stack gap="default">
                                    {ai.canUpdate && item.saved && !active && (
                                        <Inline>
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                onClick={() => activate(item)}
                                                ariaLabel={`${t('admin.ai.use')}: ${providerName(item.value)}`}
                                            >
                                                {t('admin.ai.use')}
                                            </Button>
                                        </Inline>
                                    )}
                                    {fields}
                                </Stack>
                            </Collapsible>
                        );
                    })}
                </Stack>
            </Surface>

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
        </Stack>
    );
}
