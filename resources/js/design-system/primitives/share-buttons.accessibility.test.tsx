import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { ShareButtons } from './share-buttons';

vi.mock('@/i18n', () => ({
    useTranslation: () => ({
        t: (key: string, params?: Record<string, string>) =>
            params ? `${key}:${Object.values(params).join(',')}` : key,
    }),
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
    document.body.innerHTML = '';
    vi.unstubAllGlobals();
});

describe('ShareButtons', () => {
    it('renders encoded links with safe rel and no device buttons without browser support', async () => {
        vi.stubGlobal('navigator', {});
        const view = await render(
            <ShareButtons url="https://example.test/a?x=1&y=2" title="A & B" />,
        );

        const hrefs = [...view.querySelectorAll('a')].map((a) => a.href);
        expect(hrefs).toContain(
            'https://www.linkedin.com/sharing/share-offsite/?url=https%3A%2F%2Fexample.test%2Fa%3Fx%3D1%26y%3D2',
        );
        expect(hrefs).toContain(
            'https://twitter.com/intent/tweet?url=https%3A%2F%2Fexample.test%2Fa%3Fx%3D1%26y%3D2&text=A%20%26%20B',
        );
        expect(hrefs).toContain(
            'mailto:?subject=A%20%26%20B&body=https%3A%2F%2Fexample.test%2Fa%3Fx%3D1%26y%3D2',
        );
        const external = view.querySelector('a[target="_blank"]');
        expect(external?.getAttribute('rel')).toBe('noopener noreferrer');
        expect(view.querySelectorAll('button')).toHaveLength(0);
        expect(
            view.querySelector('[role="group"]')?.getAttribute('aria-label'),
        ).toBe('share.label');
    });

    it('copies the url and announces it', async () => {
        const writeText = vi.fn().mockResolvedValue(undefined);
        vi.stubGlobal('navigator', { clipboard: { writeText } });
        const view = await render(
            <ShareButtons
                url="https://example.test/a"
                title="A"
                networks={['x']}
            />,
        );

        expect(view.querySelectorAll('a')).toHaveLength(1);
        const button = view.querySelector('button') as HTMLButtonElement;
        await act(async () => button.click());

        expect(writeText).toHaveBeenCalledWith('https://example.test/a');
        expect(button.textContent).toBe('share.copied');
    });

    it('offers the device share sheet when available', async () => {
        const share = vi.fn().mockResolvedValue(undefined);
        vi.stubGlobal('navigator', { share });
        const view = await render(
            <ShareButtons url="https://example.test/a" title="A" />,
        );

        const button = view.querySelector('button') as HTMLButtonElement;
        await act(async () => button.click());

        expect(share).toHaveBeenCalledWith({
            title: 'A',
            url: 'https://example.test/a',
        });
    });
});
