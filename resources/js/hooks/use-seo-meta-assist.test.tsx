import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import type { RichTextDocument } from '@/design-system/primitives';
import {
    useSeoMetaAssist,
    type SeoMetaAssist,
    type SeoMetaAssistSource,
} from './use-seo-meta-assist';

const post = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');

    function useHttp() {
        const transform = React.useRef<() => unknown>(() => ({}));

        return {
            transform: (callback: () => unknown) => {
                transform.current = callback;
            },
            post: (url: string) => post(url, transform.current()),
        };
    }

    return { useHttp };
});

vi.mock('@/i18n', () => ({
    useTranslation: () => ({ t: (key: string) => key }),
}));

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

type SentInput = {
    subject: string;
    locale: string;
    title: string;
    text: string;
};

const mountedRoots: Root[] = [];
let captured: SeoMetaAssist | undefined;

function Harness({ source }: { source: SeoMetaAssistSource }) {
    const assist = useSeoMetaAssist({ enabled: true, subject: 'article' });

    captured = assist?.(source);

    return null;
}

async function render(source: SeoMetaAssistSource): Promise<SeoMetaAssist> {
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    mountedRoots.push(root);

    await act(async () => {
        root.render(<Harness source={source} />);
    });

    if (!captured) {
        throw new Error('The assist was not created');
    }

    return captured;
}

function sentInput(): SentInput {
    return post.mock.calls[0][1] as SentInput;
}

afterEach(async () => {
    await act(async () => {
        mountedRoots.splice(0).forEach((root) => root.unmount());
    });
    document.body.replaceChildren();
    post.mockClear();
    captured = undefined;
});

const emptyDocument: RichTextDocument = { type: 'doc', content: [] };

describe('useSeoMetaAssist', () => {
    it('sends the markdown source of a markdown body unchanged', async () => {
        const markdown =
            '## Heading\n\nA paragraph with **bold** text.\n\n- item';
        const assist = await render({
            locale: 'en',
            title: ' Title ',
            body: emptyDocument,
            bodyMarkdown: markdown,
        });

        await act(async () => {
            await assist.metaDescription.request();
        });

        expect(post).toHaveBeenCalledTimes(1);
        expect(sentInput()).toEqual({
            subject: 'article',
            locale: 'en',
            title: 'Title',
            text: markdown,
        });
    });

    it('sends the plain text of a rich text body when there is no markdown', async () => {
        const assist = await render({
            locale: 'en',
            title: 'Title',
            body: {
                type: 'doc',
                content: [
                    {
                        type: 'heading',
                        attrs: { level: 2 },
                        content: [{ type: 'text', text: 'Heading' }],
                    },
                    {
                        type: 'paragraph',
                        content: [{ type: 'text', text: 'Body' }],
                    },
                ],
            },
        });

        await act(async () => {
            await assist.slug.request();
        });

        expect(sentInput().text).toBe('Heading\nBody');
    });

    it('cuts a markdown body to the request limit', async () => {
        const assist = await render({
            locale: 'en',
            title: 'Title',
            body: emptyDocument,
            bodyMarkdown: 'x'.repeat(20_050),
        });

        await act(async () => {
            await assist.metaDescription.request();
        });

        expect(sentInput().text).toHaveLength(20_000);
    });

    it('asks once for both fields of an unchanged markdown body', async () => {
        const assist = await render({
            locale: 'en',
            title: 'Title',
            body: emptyDocument,
            bodyMarkdown: '## Heading',
        });

        await act(async () => {
            await assist.metaDescription.request();
            await assist.slug.request();
        });

        expect(post).toHaveBeenCalledTimes(1);
    });
});
