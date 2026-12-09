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

const roots: Root[] = [];

async function render(node: React.ReactNode): Promise<HTMLElement> {
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    roots.push(root);
    await act(async () => root.render(node));

    return container;
}

afterEach(() => {
    roots.splice(0).forEach((root) => act(() => root.unmount()));
    document.head.innerHTML = '';
    document.body.innerHTML = '';
    delete (window as { turnstile?: unknown }).turnstile;
    page.props = {};
    vi.restoreAllMocks();
});

describe('TurnstileField', () => {
    it('renders nothing and loads nothing without a site key', async () => {
        const view = await render(<TurnstileField onToken={() => {}} />);

        expect(view.innerHTML).toBe('');
        expect(document.head.querySelector('script')).toBeNull();
    });

    it('loads the script, renders the widget and passes tokens on', async () => {
        page.props = { turnstileSiteKey: 'site-key' };
        const onToken = vi.fn();
        const render_ = vi.fn().mockReturnValue('widget-1');
        const reset = vi.fn();
        const remove = vi.fn();
        window.turnstile = { render: render_, reset, remove };

        // Capture the script instead of attaching it, so nothing is fetched.
        const appended: HTMLScriptElement[] = [];
        vi.spyOn(document.head, 'append').mockImplementation(((
            ...nodes: HTMLScriptElement[]
        ) => {
            appended.push(...nodes);
        }) as typeof document.head.append);

        const view = await render(
            <TurnstileField onToken={onToken} resetSignal={0} />,
        );

        const script = appended[0];
        expect(script.getAttribute('src')).toBe(
            'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit',
        );
        await act(async () => script.onload?.(new Event('load')));

        expect(render_).toHaveBeenCalledTimes(1);
        const options = render_.mock.calls[0][1];
        expect(options.sitekey).toBe('site-key');

        await act(async () => options.callback('token-123'));
        expect(onToken).toHaveBeenLastCalledWith('token-123');
        await act(async () => options['expired-callback']());
        expect(onToken).toHaveBeenLastCalledWith('');

        expect(view.querySelector('[role="alert"]')).toBeNull();
    });

    it('shows the server error under the widget', async () => {
        page.props = { turnstileSiteKey: 'site-key' };
        const view = await render(
            <TurnstileField onToken={() => {}} error="Not a robot?" />,
        );

        expect(view.querySelector('[role="alert"]')?.textContent).toBe(
            'Not a robot?',
        );
    });
});
