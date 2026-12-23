import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { AiSettingsPanel } from '@/components/admin/ai-settings-panel';
import { I18nProvider } from '@/i18n';

const { reload, put } = vi.hoisted(() => ({
    reload: vi.fn(),
    put: vi.fn(),
}));

vi.mock('@inertiajs/react', () => ({
    router: { delete: vi.fn(), put, reload, on: () => () => {} },
    usePage: () => ({ props: {} }),
    useForm: <T extends Record<string, unknown>>(initial: T) => ({
        data: initial,
        errors: {},
        processing: false,
        setData: vi.fn(),
        clearErrors: vi.fn(),
        reset: vi.fn(),
        submit: vi.fn(),
    }),
}));

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

const initialPage = {
    props: {
        i18n: {
            area: 'admin',
            locale: 'en',
            defaultLocale: 'en',
            messages: {},
            fallback: 'en',
            dir: 'ltr',
            availableLocales: [],
        },
    },
} as unknown as Page<PageProps & SharedPageProps>;

const roots: Root[] = [];

const providers: App.Data.Admin.System.AiProviderOptionData[] = (
    [
        'anthropic',
        'openai',
        'openrouter',
        'ollama',
        'openai-compatible',
        'bedrock',
    ] as const
).map((value) => ({
    value,
    requiresKey: value !== 'ollama',
    requiresModel: value === 'openai-compatible',
    usesUrl: value === 'ollama' || value === 'openai-compatible',
    usesRegion: value === 'bedrock',
    saved: false,
    hasKey: false,
    model: null,
    url: null,
    region: null,
    listsModels: value === 'openrouter',
}));

type StoredSettings = Partial<App.Data.Admin.System.AiSettingsData> &
    Pick<
        App.Data.Admin.System.AiSettingsData,
        | 'provider'
        | 'hasPanelKey'
        | 'environmentConfigured'
        | 'assistantEnabled'
    >;

async function render(
    stored: StoredSettings,
    models?: App.Data.Admin.System.AiModelData[],
    modelsOf: App.Enums.AiProvider = 'openrouter',
    unfold: App.Enums.AiProvider | null = stored.provider ?? 'anthropic',
) {
    const ai: App.Data.Admin.System.AiSettingsData = {
        model: null,
        url: null,
        region: null,
        hasPanelSettings: stored.hasPanelKey,
        canUpdate: true,
        ...stored,
        providers: providers.map((item) =>
            item.value === stored.provider
                ? {
                      ...item,
                      saved: true,
                      hasKey: stored.hasPanelKey,
                      model: stored.model ?? null,
                      url: stored.url ?? null,
                      listsModels:
                          item.listsModels ||
                          (stored.hasPanelKey && item.value === 'anthropic'),
                  }
                : (stored.providers?.find(
                      (other) => other.value === item.value,
                  ) ?? item),
        ),
    };
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    roots.push(root);

    await act(async () => {
        root.render(
            <I18nProvider initialPage={initialPage}>
                <AiSettingsPanel
                    ai={ai}
                    providerModels={models && { provider: modelsOf, models }}
                />
            </I18nProvider>,
        );
    });

    if (unfold) {
        await act(async () => row(container, unfold)?.click());
    }

    return container;
}

/** The folding row of one provider. */
function row(
    container: HTMLElement,
    value: App.Enums.AiProvider,
): HTMLButtonElement | undefined {
    return Array.from(
        container.querySelectorAll<HTMLButtonElement>('button[aria-expanded]'),
    ).find(
        (button) =>
            (button.textContent ?? '').split('admin.ai.badge')[0] ===
            `admin.ai.providers.${value}`,
    );
}

/** The model select trigger: the only combobox of the form. */
function modelTrigger(container: HTMLElement): Element | undefined {
    return container.querySelectorAll('button[role="combobox"]')[0];
}

function buttonLabels(container: HTMLElement): string[] {
    return Array.from(container.querySelectorAll('button')).map(
        (button) => button.textContent ?? '',
    );
}

afterEach(async () => {
    await act(async () => roots.splice(0).forEach((root) => root.unmount()));
    document.body.innerHTML = '';
});

describe('AiSettingsPanel', () => {
    it('starts with every provider folded', async () => {
        const container = await render(
            {
                provider: 'openai',
                hasPanelKey: true,
                environmentConfigured: false,
                assistantEnabled: true,
            },
            undefined,
            'openrouter',
            null,
        );

        expect(row(container, 'openai')?.getAttribute('aria-expanded')).toBe(
            'false',
        );
        expect(container.querySelector('input')).toBeNull();
    });

    it('requires a key and offers no removal when the panel stores none', async () => {
        const container = await render({
            provider: null,
            hasPanelKey: false,
            environmentConfigured: false,
            assistantEnabled: false,
        });
        const keyInput = container.querySelector<HTMLInputElement>(
            'input[name="api_key"]',
        );

        expect(keyInput?.required).toBe(true);
        expect(keyInput?.value).toBe('');
        expect(container.textContent).toContain('admin.ai.statusMissing');
        expect(container.textContent).toContain('admin.ai.assistantDisabled');
        expect(buttonLabels(container)).not.toContain('admin.ai.remove');
    });

    it('keeps the stored key optional and offers removal when the panel stores one', async () => {
        const container = await render({
            provider: 'openai',
            hasPanelKey: true,
            environmentConfigured: true,
            assistantEnabled: true,
        });
        const keyInput = container.querySelector<HTMLInputElement>(
            'input[name="api_key"]',
        );

        expect(keyInput?.required).toBe(false);
        expect(keyInput?.type).toBe('password');
        expect(container.textContent).toContain('admin.ai.activeLabel');
        expect(container.textContent).not.toContain(
            'admin.ai.assistantDisabled',
        );
        expect(buttonLabels(container)).toContain('admin.ai.remove');
    });

    it('shows the server configuration as the key source when only the environment has one', async () => {
        const container = await render({
            provider: null,
            hasPanelKey: false,
            environmentConfigured: true,
            assistantEnabled: true,
        });

        expect(container.textContent).toContain('admin.ai.statusEnvironment');
    });

    it('asks for the address and model, but no key, as the stored provider requires', async () => {
        const container = await render({
            provider: 'ollama',
            url: 'https://api.example.com',
            model: 'synthetic-model',
            hasPanelKey: false,
            hasPanelSettings: true,
            environmentConfigured: false,
            assistantEnabled: true,
        });
        const input = (name: string) =>
            container.querySelector<HTMLInputElement>(`input[name="${name}"]`);

        expect(input('url')?.value).toBe('https://api.example.com');
        expect(input('url')?.required).toBe(true);
        expect(input('model')).toBeNull();
        expect(container.textContent).toContain('admin.ai.modelsSaveFirst');
        expect(input('api_key')?.required).toBe(false);
        expect(input('region')).toBeNull();
        expect(container.textContent).toContain('admin.ai.activeLabel');
        expect(buttonLabels(container)).toContain('admin.ai.remove');
    });
    it('lists saved keys and switches to one without typing it again', async () => {
        put.mockClear();

        const container = await render({
            provider: 'openai',
            hasPanelKey: true,
            environmentConfigured: false,
            assistantEnabled: true,
            providers: [
                {
                    ...providers[0],
                    saved: true,
                    hasKey: true,
                    model: 'synthetic-model',
                },
            ],
        });
        await act(async () => row(container, 'anthropic')?.click());

        const use = container.querySelector<HTMLButtonElement>(
            'button[aria-label="admin.ai.use: admin.ai.providers.anthropic"]',
        );

        expect(use).not.toBeNull();
        expect(
            container.querySelector(
                'button[aria-label="admin.ai.use: admin.ai.providers.openai"]',
            ),
        ).toBeNull();

        await act(async () => use?.click());

        expect(put).toHaveBeenCalledWith(
            expect.stringContaining('/admin/system/ai'),
            {
                provider: 'anthropic',
                model: 'synthetic-model',
                url: '',
                region: '',
                api_key: '',
            },
            { preserveScroll: true },
        );
    });

    it('offers the models of another provider without prices', async () => {
        const container = await render(
            {
                provider: 'anthropic',
                hasPanelKey: true,
                environmentConfigured: false,
                assistantEnabled: true,
                model: 'claude-x',
            },
            [
                {
                    id: 'claude-x',
                    name: 'Claude X',
                    promptPerMillion: null,
                    completionPerMillion: null,
                    supportsTools: true,
                    recommended: null,
                },
            ],
            'anthropic',
        );

        expect(modelTrigger(container)?.textContent).toBe('Claude X');
        expect(container.textContent).toContain('admin.ai.modelsHintNoPrices');
    });

    it('shows an account that only views what is saved, and never asks a provider', async () => {
        reload.mockClear();

        const container = await render({
            provider: 'openrouter',
            model: 'vendor/good',
            hasPanelKey: true,
            environmentConfigured: false,
            assistantEnabled: true,
            canUpdate: false,
            providers: [
                {
                    ...providers[0],
                    saved: true,
                    hasKey: true,
                    model: 'synthetic-model',
                },
            ],
        });
        const model = container.querySelector<HTMLInputElement>(
            'input[name="model"]',
        );

        expect(model?.value).toBe('vendor/good');
        expect(model?.readOnly).toBe(true);
        expect(container.querySelector('input[name="api_key"]')).toBeNull();
        expect(container.textContent).toContain('admin.ai.badgeKey');
        expect(reload).not.toHaveBeenCalled();

        await act(async () => row(container, 'anthropic')?.click());

        expect(
            buttonLabels(container).filter((label) =>
                /^admin\.ai\.(save|remove|use)$/.test(label),
            ),
        ).toEqual([]);
    });

    describe('OpenRouter model list', () => {
        const stored = {
            provider: 'openrouter',
            hasPanelKey: true,
            environmentConfigured: false,
            assistantEnabled: true,
            model: 'vendor/good',
        } as const;
        const models: App.Data.Admin.System.AiModelData[] = [
            {
                id: 'vendor/good',
                name: 'Good model',
                promptPerMillion: 0.13,
                completionPerMillion: 0.59,
                supportsTools: true,
                recommended: 'bestValue',
            },
            {
                id: 'vendor/plain',
                name: 'Plain model',
                promptPerMillion: 0.5,
                completionPerMillion: null,
                supportsTools: false,
                recommended: null,
            },
        ];

        it('asks for the list once OpenRouter is unfolded and never shows a text field', async () => {
            reload.mockClear();

            const container = await render(stored);

            expect(reload).toHaveBeenCalledWith({
                only: ['providerModels'],
                data: { provider: 'openrouter' },
            });
            expect(container.querySelector('input[name="model"]')).toBeNull();
            expect(container.textContent).toContain('admin.ai.modelsLoading');
        });

        it('does not ask for the list of another provider', async () => {
            reload.mockClear();

            await render({ ...stored, provider: 'openai', model: null });

            expect(reload).not.toHaveBeenCalled();
        });

        it('shows a select with prices and our recommendation', async () => {
            const container = await render(stored, models);
            const trigger = modelTrigger(container);

            expect(container.querySelector('input[name="model"]')).toBeNull();
            expect(trigger?.textContent).toContain(
                '★ Good model · $0.13 / $0.59',
            );
            expect(container.textContent).toContain(
                'admin.ai.recommendations.bestValue',
            );
            expect(container.textContent).not.toContain(
                'admin.ai.noToolsTitle',
            );
        });

        it('warns about a model without tool calling', async () => {
            const container = await render(
                { ...stored, model: 'vendor/plain' },
                models,
            );

            expect(container.textContent).toContain('admin.ai.noToolsTitle');
            expect(container.textContent).toContain('admin.ai.noToolsSuffix');
            expect(container.textContent).toContain('$0.5 / ?');
        });

        it('keeps a saved model that the list no longer has selectable', async () => {
            const container = await render(
                { ...stored, model: 'vendor/retired' },
                models,
            );

            expect(modelTrigger(container)?.textContent).toContain(
                'vendor/retired',
            );
        });

        it('offers a retry and no text field when OpenRouter did not answer', async () => {
            const container = await render({ ...stored, model: null }, []);

            expect(container.querySelector('input[name="model"]')).toBeNull();
            expect(modelTrigger(container)).toBeUndefined();
            expect(container.textContent).toContain(
                'admin.ai.modelsUnavailable',
            );
            expect(buttonLabels(container)).toContain('admin.ai.modelsRetry');
        });

        it('types the model only where no list exists', async () => {
            const container = await render({
                ...stored,
                provider: 'bedrock',
                model: null,
            });

            expect(
                container.querySelector('input[name="model"]'),
            ).not.toBeNull();
        });
    });
});
