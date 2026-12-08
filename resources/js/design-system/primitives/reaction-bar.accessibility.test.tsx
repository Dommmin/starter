import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { ReactionBar } from './reaction-bar';

type Options = {
    onHttpException: (response: { status: number }) => boolean;
};

const put = vi.fn<(url: string, data: object, options: Options) => void>();

vi.mock('@inertiajs/react', async () => {
    const react = await import('react');

    return {
        Link: ({ href, ...props }: { href: string }) =>
            react.createElement('a', { href, ...props }),
        router: {
            put: (url: string, data: object, options: Options) =>
                put(url, data, options),
        },
    };
});

vi.mock('@/i18n', () => ({
    useTranslation: () => ({ t: (key: string) => key }),
}));

const base: App.Data.Reactions.ReactionData = {
    likes: 3,
    dislikes: 1,
    mine: 0,
    url: '/articles/hello/reaction',
    signInUrl: null,
};

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

const roots: Root[] = [];

async function render(reactions: App.Data.Reactions.ReactionData) {
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    roots.push(root);

    await act(async () => {
        root.render(<ReactionBar reactions={reactions} reload="reactions" />);
    });

    return container;
}

afterEach(async () => {
    await act(async () => roots.splice(0).forEach((root) => root.unmount()));
    document.body.innerHTML = '';
    put.mockClear();
});

describe('ReactionBar', () => {
    it('counts the vote at once and ignores a second click while sending', async () => {
        const container = await render(base);
        const like = container.querySelector('button')!;

        await act(async () => like.click());
        await act(async () => like.click());

        expect(put).toHaveBeenCalledTimes(1);
        expect(put.mock.calls[0][1]).toEqual({ value: 1 });
        expect(like.getAttribute('aria-pressed')).toBe('true');
        expect(like.textContent).toBe('4');
    });

    it('takes the own vote back on a second choice', async () => {
        const container = await render({ ...base, mine: 1 });

        await act(async () => container.querySelector('button')!.click());

        expect(put.mock.calls[0][1]).toEqual({ value: 0 });
        expect(container.querySelector('button')!.textContent).toBe('2');
    });

    it('returns to the server value when the vote is refused', async () => {
        const container = await render(base);
        const like = container.querySelector('button')!;
        await act(async () => like.click());

        await act(async () => {
            put.mock.calls[0][2].onHttpException({ status: 429 });
        });

        expect(like.textContent).toBe('3');
        expect(like.getAttribute('aria-pressed')).toBe('false');
        expect(container.querySelector('[role="alert"]')?.textContent).toBe(
            'reactions.tooManyAttempts',
        );
    });

    it('offers a guest links to sign in instead of buttons', async () => {
        const container = await render({
            ...base,
            url: null,
            signInUrl: '/login',
        });

        expect(container.querySelector('button')).toBeNull();
        expect(
            [...container.querySelectorAll('a')].map((a) =>
                a.getAttribute('href'),
            ),
        ).toEqual(['/login', '/login']);
    });
});
