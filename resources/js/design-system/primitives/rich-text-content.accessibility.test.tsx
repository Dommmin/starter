import { renderToString } from 'react-dom/server';
import { describe, expect, it } from 'vite-plus/test';
import { I18nProvider } from '@/i18n';
import { RichTextContent } from './rich-text-content';

const html =
    '<h2>Offer</h2><p>Read <a href="https://example.test" rel="noopener noreferrer nofollow">more</a> and <code>npm ci</code>.</p><ul><li><p>One</p></li></ul><blockquote><p>Quote</p></blockquote>';

describe('RichTextContent', () => {
    it('renders server-sanitised HTML with semantic structure in SSR output', () => {
        const output = renderToString(<RichTextContent html={html} />);
        const container = document.createElement('div');
        container.innerHTML = output;

        expect(container.querySelector('h2')?.textContent).toBe('Offer');
        expect(container.querySelector('a')?.getAttribute('href')).toBe(
            'https://example.test',
        );
        expect(container.querySelector('ul li')?.textContent).toBe('One');
        expect(container.querySelector('blockquote')?.textContent).toBe(
            'Quote',
        );
        expect(container.querySelector('code')?.textContent).toBe('npm ci');
    });

    it('turns a video block into a player that loads nothing before a click', () => {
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
        } as unknown as Parameters<typeof I18nProvider>[0]['initialPage'];
        const output = renderToString(
            <I18nProvider initialPage={initialPage}>
                <RichTextContent html='<p>Before</p><div data-video="youtube" data-video-id="dQw4w9WgXcQ"><a href="https://www.youtube.com/watch?v=dQw4w9WgXcQ" rel="noopener noreferrer">https://www.youtube.com/watch?v=dQw4w9WgXcQ</a></div><p>After</p>' />
            </I18nProvider>,
        );
        const container = document.createElement('div');
        container.innerHTML = output;

        expect(
            Array.from(container.querySelectorAll('p'), (p) => p.textContent),
        ).toEqual(expect.arrayContaining(['Before', 'After']));
        expect(container.querySelector('button')).not.toBeNull();
        expect(container.querySelector('iframe')).toBeNull();
        expect(container.querySelector('[data-video]')).toBeNull();
    });
});
