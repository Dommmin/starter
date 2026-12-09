import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { TurnstileField } from './turnstile-field';

const page = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));

vi.mock('@inertiajs/react', () => ({ usePage: () => page }));
vi.mock('@/i18n', () => ({
    useTranslation: () => ({ t: (key: string) => key }),
}));

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

type Options = {
    sitekey: string;
    callback: (token: string) => void;
    'expired-callback': () => void;
    'error-callback': () => void;
};

const mounted: Root[] = [];

function fakeApi() {
    const calls = { options: undefined as Options | undefined };
    const api = {
        render: vi.fn((_element: HTMLElement, options: Options) => {
            calls.options = options;

            return 'widget-1';
        }),
        reset: vi.fn(),
        remove: vi.fn(),
    };
    window.turnstile = api;

    return { api, calls };
}

async function mount(element: React.ReactElement) {
    const container = document.createElement('div');
    document.body.appendChild(container);
    const root = createRoot(container);
    mounted.push(root);
    await act(async () => root.render(element));

    return { container, root };
}

afterEach(() => {
    for (const root of mounted.splice(0)) {
        act(() => root.unmount());
    }

    document.body.innerHTML = '';
    delete window.turnstile;
    page.props = {};
});

describe('TurnstileField', () => {
    it('renders nothing and loads nothing while no site key is shared', async () => {
        const { container } = await mount(
            <TurnstileField onToken={() => {}} />,
        );

        expect(container.innerHTML).toBe('');
        expect(
            document.querySelector('script[src*="challenges.cloudflare.com"]'),
        ).toBeNull();
    });

    it('renders the widget with the public site key and reports its tokens', async () => {
        page.props = { turnstile: { siteKey: 'site-key' } };
        const { api, calls } = fakeApi();
        const onToken = vi.fn();

        const { container } = await mount(<TurnstileField onToken={onToken} />);

        expect(
            container
                .querySelector('[role="group"]')
                ?.getAttribute('aria-label'),
        ).toBe('turnstile.label');
        expect(api.render).toHaveBeenCalledOnce();
        expect(calls.options?.sitekey).toBe('site-key');

        act(() => calls.options?.callback('token-1'));
        act(() => calls.options?.['expired-callback']());

        expect(onToken.mock.calls).toEqual([['token-1'], ['']]);
    });

    it('shows the server error and restarts the challenge when the reset key changes', async () => {
        page.props = { turnstile: { siteKey: 'site-key' } };
        const { api } = fakeApi();
        const onToken = vi.fn();

        const { container, root } = await mount(
            <TurnstileField
                onToken={onToken}
                error="Complete the check"
                resetKey={0}
            />,
        );

        expect(container.querySelector('[role="alert"]')?.textContent).toBe(
            'Complete the check',
        );
        expect(api.reset).not.toHaveBeenCalled();

        await act(async () =>
            root.render(<TurnstileField onToken={onToken} resetKey={1} />),
        );

        expect(api.reset).toHaveBeenCalledWith('widget-1');
        expect(onToken).toHaveBeenLastCalledWith('');
    });

    it('removes the widget when it unmounts', async () => {
        page.props = { turnstile: { siteKey: 'site-key' } };
        const { api } = fakeApi();

        const { root } = await mount(<TurnstileField onToken={() => {}} />);
        await act(async () => root.unmount());

        expect(api.remove).toHaveBeenCalledWith('widget-1');
    });
});
