import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { I18nProvider } from '@/i18n';
import ApiTokens from './api-tokens';

type Listener = (event: { detail: Record<string, unknown> }) => void;

const { deleteMock, listeners } = vi.hoisted(() => ({
    deleteMock: vi.fn(),
    listeners: new Map<string, Set<unknown>>(),
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    usePage: () => ({ props: {} }),
    router: {
        on: (name: string, listener: unknown) => {
            const registered = listeners.get(name) ?? new Set();
            listeners.set(name, registered.add(listener));

            return () => registered.delete(listener);
        },
        delete: deleteMock,
    },
    useForm: <Data extends Record<string, unknown>>(data: Data) => ({
        data,
        errors: {},
        processing: false,
        setData: () => {},
        reset: () => {},
        submit: (
            _route: unknown,
            options: { onSuccess: (page: unknown) => void },
        ) => options.onSuccess({ flash: { apiToken: 'synthetic-token' } }),
    }),
}));

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

const initialPage = {
    props: {
        i18n: {
            area: 'public',
            locale: 'en',
            defaultLocale: 'en',
            messages: {},
            fallback: 'en',
            dir: 'ltr',
            availableLocales: [],
        },
    },
} as unknown as Page<PageProps & SharedPageProps>;

let root: Root;

afterEach(async () => {
    await act(async () => root.unmount());
    document.body.replaceChildren();
    deleteMock.mockReset();
});

async function emit(name: string, detail: Record<string, unknown>) {
    await act(async () => {
        listeners
            .get(name)
            ?.forEach((listener) => (listener as Listener)({ detail }));
    });
}

async function press(scope: ParentNode) {
    await act(async () => {
        Array.from(scope.querySelectorAll('button'))
            .find(
                (button) => button.textContent === 'settings.apiTokens.revoke',
            )
            ?.click();
    });
}

async function render(canIssue: boolean) {
    const container = document.createElement('div');
    document.body.append(container);
    root = createRoot(container);
    await act(async () => {
        root.render(
            <I18nProvider initialPage={initialPage}>
                <ApiTokens
                    tokens={[
                        {
                            id: 3,
                            name: 'Script',
                            canPublish: false,
                            createdAt: '2026-12-01T10:00:00Z',
                            lastUsedAt: null,
                            expiresAt: null,
                        },
                    ]}
                    canIssue={canIssue}
                    canPublish={false}
                    endpoint="/api/articles"
                />
            </I18nProvider>,
        );
    });

    return container;
}

async function revoke(container: HTMLElement) {
    await press(container);
    const dialog = document.querySelector('[role="dialog"]');
    expect(dialog).not.toBeNull();
    await press(dialog!);
}

describe('ApiTokens', () => {
    it('closes the question before the server answers', async () => {
        await revoke(await render(false));

        // The password prompt repeats the request without its callbacks.
        expect(deleteMock).toHaveBeenCalledOnce();
        expect(document.querySelector('[role="dialog"]')).toBeNull();
    });

    it('hides the shown token after a repeated revocation', async () => {
        const container = await render(true);
        await act(async () => {
            container
                .querySelector('form')
                ?.dispatchEvent(
                    new Event('submit', { bubbles: true, cancelable: true }),
                );
        });
        const shown = () =>
            container.querySelector('[name="createdToken"]') !== null;
        expect(shown()).toBe(true);

        await revoke(container);
        const visit = async (id: string, succeeds: boolean) => {
            await emit('start', {
                visit: {
                    id,
                    method: 'delete',
                    url: new URL(
                        '/settings/api-tokens/3',
                        window.location.origin,
                    ),
                },
            });
            if (succeeds) {
                await emit('success', { visitId: id });
            }
            await emit('finish', { visit: { id } });
        };

        // The password is asked for first: the token is still valid.
        await visit('first', false);
        expect(shown()).toBe(true);

        await visit('repeated', true);
        expect(shown()).toBe(false);
    });
});
