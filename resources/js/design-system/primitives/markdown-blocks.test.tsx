import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { MarkdownContent } from './markdown-content';
import type { MarkdownMedia } from './markdown-media-image';

vi.mock('@/i18n', () => ({
    useTranslation: () => ({
        t: (key: string, params?: Record<string, unknown>) =>
            params ? `${key}:${Object.values(params).join(',')}` : key,
    }),
}));

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

const labels = { copy: 'Copy', copied: 'Copied' };

const photo = (id: number): MarkdownMedia => ({
    src: `/media/${id}-1280.jpg`,
    srcset: `/media/${id}-640.jpg 640w`,
    sources: [],
    width: 1280,
    height: 720,
});
const media = { '1': photo(1), '2': photo(2), '3': photo(3) };

const roots: Root[] = [];

async function render(markdown: string): Promise<HTMLElement> {
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    roots.push(root);
    await act(async () =>
        root.render(
            <MarkdownContent
                markdown={markdown}
                media={media}
                labels={labels}
            />,
        ),
    );

    return container;
}

afterEach(() => {
    roots.splice(0).forEach((root) => act(() => root.unmount()));
    document.body.innerHTML = '';
});

describe('video block', () => {
    it('turns a bare YouTube address into a click-to-load embed without a frame', async () => {
        const view = await render(
            'Intro\n\nhttps://youtu.be/dQw4w9WgXcQ\n\nOutro',
        );

        expect(view.querySelector('iframe')).toBeNull();
        expect(view.querySelector('button')?.getAttribute('aria-label')).toBe(
            'video.load:YouTube',
        );
        expect(view.querySelector('figcaption a')?.getAttribute('href')).toBe(
            'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        );

        await act(async () => view.querySelector('button')?.click());

        expect(view.querySelector('iframe')?.getAttribute('src')).toBe(
            'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?autoplay=1&rel=0',
        );
    });

    it('builds a Vimeo frame from the id only', async () => {
        const view = await render('https://vimeo.com/123456789');
        await act(async () => view.querySelector('button')?.click());

        expect(view.querySelector('iframe')?.getAttribute('src')).toBe(
            'https://player.vimeo.com/video/123456789?autoplay=1&dnt=1',
        );
    });

    it.each([
        '[Watch it](https://youtu.be/dQw4w9WgXcQ)',
        'https://youtube.com.evil.example/watch?v=dQw4w9WgXcQ',
        'See https://youtu.be/dQw4w9WgXcQ here',
    ])('leaves %s as ordinary text or link', async (source) => {
        const view = await render(source);

        expect(view.querySelector('button')).toBeNull();
        expect(view.querySelector('iframe')).toBeNull();
    });
});

describe('gallery block', () => {
    it('turns two or more images in one paragraph into a gallery with a lightbox', async () => {
        const view = await render(
            '![First](media:1)\n![Second](media:2)\n![Third](media:3)',
        );

        const thumbs = view.querySelectorAll('ul button');
        expect(thumbs).toHaveLength(3);

        await act(async () => (thumbs[0] as HTMLButtonElement).click());

        const dialog = document.body.querySelector('[role="dialog"]');
        expect(dialog).not.toBeNull();
        expect(dialog?.querySelector('img')?.getAttribute('alt')).toBe('First');

        await act(async () =>
            dialog?.dispatchEvent(
                new KeyboardEvent('keydown', {
                    key: 'ArrowRight',
                    bubbles: true,
                }),
            ),
        );
        expect(
            document.body
                .querySelector('[role="dialog"] img')
                ?.getAttribute('alt'),
        ).toBe('Second');

        await act(async () =>
            document.body
                .querySelector<HTMLButtonElement>(
                    '[aria-label="gallery.close"]',
                )
                ?.click(),
        );
        expect(document.body.querySelector('[role="dialog"]')).toBeNull();
    });

    it('keeps a single image as a plain image', async () => {
        const view = await render('![Only](media:1)');

        expect(view.querySelector('ul')).toBeNull();
        expect(view.querySelectorAll('img')).toHaveLength(1);
    });

    it('does not make a gallery from images mixed with text', async () => {
        const view = await render('![A](media:1) and ![B](media:2)');

        expect(view.querySelector('ul')).toBeNull();
        expect(view.querySelectorAll('img')).toHaveLength(2);
    });
});
