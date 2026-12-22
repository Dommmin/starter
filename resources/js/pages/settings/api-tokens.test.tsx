import type { Page, PageProps, SharedPageProps } from '@inertiajs/core';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { I18nProvider } from '@/i18n';
import ApiTokens from './api-tokens';

const deleteMock = vi.fn();

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    usePage: () => ({ props: {} }),
    router: {
        on: () => () => {},
        delete: (...args: unknown[]) => deleteMock(...args),
    },
    useForm: <Data extends Record<string, unknown>>(data: Data) => ({
        data,
        errors: {},
        processing: false,
        setData: () => {},
        reset: () => {},
        submit: () => {},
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
});

async function press(scope: ParentNode) {
    await act(async () => {
        Array.from(scope.querySelectorAll('button'))
            .find(
                (button) => button.textContent === 'settings.apiTokens.revoke',
            )
            ?.click();
    });
}

describe('ApiTokens', () => {
    it('closes the question before the server answers', async () => {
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
                        canIssue={false}
                        canPublish={false}
                        endpoint="/api/articles"
                    />
                </I18nProvider>,
            );
        });

        await press(container);
        const dialog = document.querySelector('[role="dialog"]');
        expect(dialog).not.toBeNull();
        await press(dialog!);

        // The password prompt repeats the request without its callbacks.
        expect(deleteMock).toHaveBeenCalledOnce();
        expect(document.querySelector('[role="dialog"]')).toBeNull();
    });
});
