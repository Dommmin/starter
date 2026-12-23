import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { act, useState, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { I18nProvider } from '@/i18n';
import AdminNewsletterSettings from '@/pages/admin/newsletter/settings';
import { AiSettingsPanel } from './ai-settings-panel';
import { PushSettingsPanel } from './push-settings-panel';
import { SearchConnectionPanel } from './search-connection-panel';
import { SmsSettingsPanel } from './sms-settings-panel';
import { TurnstileSettingsPanel } from './turnstile-settings-panel';

type Listener = (event: { detail: Record<string, unknown> }) => void;

const { deleteMock, listeners, pageProps } = vi.hoisted(() => ({
    deleteMock: vi.fn(),
    pageProps: {} as Record<string, unknown>,
    listeners: new Map<string, Set<unknown>>(),
}));

vi.mock('@inertiajs/react', () => ({
    router: {
        delete: deleteMock,
        reload: vi.fn(),
        on: (name: string, listener: unknown) => {
            const registered = listeners.get(name) ?? new Set();
            listeners.set(name, registered.add(listener));

            return () => registered.delete(listener);
        },
    },
    Head: () => null,
    Link: ({ children }: { children: ReactNode }) => <a>{children}</a>,
    usePage: () => ({ props: { errors: {}, ...pageProps } }),
    useForm: <T extends Record<string, unknown>>(initial: T) => {
        const [data, setData] = useState(initial);

        return {
            data,
            errors: {},
            processing: false,
            clearErrors: vi.fn(),
            // The form of a repeated request never hears about its success.
            submit: vi.fn(),
            transform: vi.fn(),
            setData: (key: string | T | ((data: T) => T), value?: unknown) =>
                setData((current) => {
                    if (typeof key === 'function') {
                        return key(current);
                    }

                    return typeof key === 'string'
                        ? { ...current, [key]: value }
                        : key;
                }),
        };
    },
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

afterEach(async () => {
    await act(async () => roots.splice(0).forEach((root) => root.unmount()));
    document.body.replaceChildren();
    deleteMock.mockReset();
    Object.keys(pageProps).forEach((key) => delete pageProps[key]);
});

async function render(node: ReactNode): Promise<HTMLElement> {
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    roots.push(root);

    await act(async () => {
        root.render(
            <I18nProvider initialPage={initialPage}>{node}</I18nProvider>,
        );
    });
    // The panels, and the providers of the AI page, are folded.
    await act(async () => {
        container
            .querySelectorAll<HTMLButtonElement>(
                'button[aria-expanded="false"]:not([aria-haspopup])',
            )
            .forEach((button) => button.click());
    });

    return container;
}

async function press(label: string) {
    await act(async () => {
        // The question comes last in the document.
        Array.from(document.querySelectorAll('button'))
            .reverse()
            .find((button) => button.textContent === label)
            ?.click();
    });
}

function fire(name: string, detail: Record<string, unknown>) {
    listeners
        .get(name)
        ?.forEach((listener) => (listener as Listener)({ detail }));
}

/** One visit to the address as the router reports it to everybody. */
async function visit(method: string, path: string, successful: boolean) {
    const visitId = `${method} ${path} ${successful}`;
    const sent = {
        id: visitId,
        method,
        url: new URL(path, window.location.origin),
    };

    await act(async () => {
        fire('start', { visit: sent });

        if (successful) {
            fire('success', { visitId });
        }

        fire('finish', { visit: sent });
    });
}

const ai: App.Data.Admin.System.AiSettingsData = {
    provider: 'anthropic',
    model: null,
    url: null,
    region: null,
    hasPanelSettings: true,
    hasPanelKey: true,
    environmentConfigured: false,
    assistantEnabled: true,
    canUpdate: true,
    providers: [
        {
            value: 'anthropic',
            requiresKey: true,
            requiresModel: false,
            usesUrl: false,
            usesRegion: false,
            saved: true,
            hasKey: true,
            model: null,
            url: null,
            region: null,
            listsModels: false,
        },
    ],
};

const panels: {
    name: string;
    node: ReactNode;
    remove: [string, string];
    secret: string | null;
    path: string;
}[] = [
    {
        name: 'AI',
        node: <AiSettingsPanel ai={ai} />,
        remove: ['admin.ai.remove', 'admin.ai.removeConfirm'],
        secret: 'api_key',
        path: '/admin/system/ai',
    },
    {
        name: 'push',
        node: (
            <PushSettingsPanel
                push={{
                    enabled: true,
                    contactEmail: 'owner@example.test',
                    devices: 1,
                    canUpdate: true,
                }}
            />
        ),
        remove: ['admin.push.remove', 'admin.push.removeConfirm'],
        secret: null,
        path: '/admin/system/push',
    },
    {
        name: 'SMS',
        node: (
            <SmsSettingsPanel
                sms={{
                    senderName: 'Bakery',
                    hasToken: true,
                    live: true,
                    canUpdate: true,
                }}
            />
        ),
        remove: ['admin.sms.remove', 'admin.sms.removeConfirm'],
        secret: 'api_token',
        path: '/admin/system/sms',
    },
    {
        name: 'Turnstile',
        node: (
            <TurnstileSettingsPanel
                turnstile={{
                    siteKey: 'synthetic-site-key',
                    hasSecret: true,
                    enabled: true,
                    canUpdate: true,
                }}
            />
        ),
        remove: ['admin.turnstile.remove', 'admin.turnstile.removeConfirm'],
        secret: 'secret_key',
        path: '/admin/system/turnstile',
    },
    {
        name: 'search connection',
        node: (
            <SearchConnectionPanel
                connection={{
                    connected: true,
                    siteUrl: 'sc-domain:example.test',
                    clientEmail: 'reader@example.test',
                    canManage: true,
                    suggestedSiteUrl: 'sc-domain:example.test',
                }}
            />
        ),
        remove: ['admin.searchStats.remove', 'admin.searchStats.remove'],
        secret: 'service_account',
        path: '/admin/search-stats/connection',
    },
];

async function expectSecretForgotten(
    node: ReactNode,
    secret: string,
    path: string,
) {
    const container = await render(node);
    const field = () =>
        container.querySelector<HTMLInputElement | HTMLTextAreaElement>(
            `[name="${secret}"]`,
        );
    const typed = field();

    await act(async () => {
        Object.getOwnPropertyDescriptor(
            Object.getPrototypeOf(typed),
            'value',
        )?.set?.call(typed, 'synthetic-secret');
        typed?.dispatchEvent(new Event('input', { bubbles: true }));
    });
    expect(field()?.value).toBe('synthetic-secret');

    // The password is asked for, then something else succeeds.
    await visit('put', path, false);
    await visit('get', '/admin/notifications', true);
    expect(field()?.value).toBe('synthetic-secret');

    await visit('put', path, true);
    expect(field()?.value).toBe('');
}

describe('settings panels behind the password prompt', () => {
    it.each(panels)(
        '$name closes the question before the answer',
        async ({ node, remove }) => {
            await render(node);
            await press(remove[0]);
            expect(document.querySelector('[role="dialog"]')).not.toBeNull();

            await press(remove[1]);

            expect(deleteMock).toHaveBeenCalledOnce();
            expect(document.querySelector('[role="dialog"]')).toBeNull();
        },
    );

    it.each(panels.filter((panel) => panel.secret !== null))(
        '$name forgets the typed secret after a repeated save, not after a refused one',
        async ({ node, secret, path }) => {
            await expectSecretForgotten(node, secret as string, path);
        },
    );

    it.each([
        ['mailerlite', 'mailerlite_api_key'],
        ['mailerlite', 'mailerlite_webhook_secret'],
        ['ses', 'ses_smtp_username'],
        ['ses', 'ses_smtp_password'],
    ])(
        'the newsletter (%s) forgets the typed %s after a repeated save',
        async (delivery, secret) => {
            Object.assign(pageProps, {
                hasApiKey: true,
                hasWebhookSecret: true,
                groupId: null,
                leadMagnetId: null,
                files: [],
                webhookUrl: 'https://example.test/webhook',
                delivery,
                sesRegion: null,
                hasSesUsername: true,
                hasSesPassword: true,
                sesConfigurationSet: null,
                sesSnsTopicArn: null,
                sesRatePerSecond: 1,
                fromName: null,
                fromAddress: null,
                defaultFrom: 'owner@example.test',
                regions: [],
                sesWebhookUrl: 'https://example.test/ses',
            });

            await expectSecretForgotten(
                <AdminNewsletterSettings />,
                secret,
                '/admin/newsletter/settings',
            );
        },
    );
});
