import { renderToString } from 'react-dom/server';
import { describe, expect, it } from 'vite-plus/test';
import { MarkdownContent } from './markdown-content';
import type { MarkdownMedia } from './markdown-media-image';

const labels = { copy: 'Copy', copied: 'Copied' };

const photo: MarkdownMedia = {
    src: '/media/7-1280.jpg',
    srcset: '/media/7-640.jpg 640w, /media/7-1280.jpg 1280w',
    sources: [{ type: 'image/avif', srcset: '/media/7-640.avif 640w' }],
    width: 1280,
    height: 720,
};

function render(
    markdown: string,
    media: Record<string, MarkdownMedia> = {},
): HTMLElement {
    const container = document.createElement('div');
    container.innerHTML = renderToString(
        <MarkdownContent markdown={markdown} media={media} labels={labels} />,
    );

    return container;
}

describe('MarkdownContent', () => {
    it('gives headings an id and an anchor link', () => {
        const container = render('## O nas\n\nTekst.');

        const heading = container.querySelector('h2');

        expect(heading?.id).toBe('o-nas');
        expect(
            heading?.querySelector('a.heading-anchor')?.getAttribute('href'),
        ).toBe('#o-nas');
        expect(heading?.textContent).toBe('O\u00A0nas');
    });

    it('keeps the id written in the heading source', () => {
        const container = render('## O nas {#zespol}');

        expect(container.querySelector('h2')?.id).toBe('zespol');
        expect(container.querySelector('h2')?.textContent).toBe('O\u00A0nas');
    });

    // Inertia looks an anchor up by the percent-encoded hash, so an id with
    // other than ASCII characters is never found and the page jumps to the top.
    it('builds ASCII ids and points links written in the text at them', () => {
        const container = render(
            [
                '[w tekście](#sprawdź-ścieżkę) [zakodowany](#sprawd%C5%BA-%C5%9Bcie%C5%BCk%C4%99)',
                '## Sprawdź ścieżkę',
                '## Łąka',
                '## Laka',
            ].join('\n\n'),
        );

        expect(
            Array.from(container.querySelectorAll('h2'), (node) => node.id),
        ).toEqual(['sprawdz-sciezke', 'laka-1', 'laka']);
        expect(
            Array.from(container.querySelectorAll('p a'), (link) =>
                link.getAttribute('href'),
            ),
        ).toEqual(['#sprawdz-sciezke', '#sprawdz-sciezke']);
        expect(container.querySelector('h2 a')?.getAttribute('href')).toBe(
            '#sprawdz-sciezke',
        );
    });

    it('drops the address of a link outside the allowlist', () => {
        const container = render('[click](javascript:alert(1))');

        expect(container.querySelector('a')?.getAttribute('href')).toBeNull();
        expect(container.textContent).toContain('click');
    });

    it('keeps http, https and mailto links', () => {
        const container = render(
            '[a](https://example.test) [b](mailto:hi@example.test)',
        );

        expect(
            Array.from(container.querySelectorAll('a')).map((link) =>
                link.getAttribute('href'),
            ),
        ).toEqual(['https://example.test', 'mailto:hi@example.test']);
    });

    it('renders a DAM image as a picture with its variants', () => {
        const container = render('![A photo](media:7)', { '7': photo });

        const image = container.querySelector('picture img');

        expect(image?.getAttribute('src')).toBe('/media/7-1280.jpg');
        expect(image?.getAttribute('alt')).toBe('A photo');
        expect(image?.getAttribute('width')).toBe('1280');
        expect(
            container.querySelector('picture source')?.getAttribute('type'),
        ).toBe('image/avif');
    });

    it('renders nothing for an image address and for an unknown asset', () => {
        const container = render(
            '![x](https://cdn.example.test/x.png)\n\n![y](media:9)',
            { '7': photo },
        );

        expect(container.querySelector('img')).toBeNull();
        expect(container.querySelector('picture')).toBeNull();
    });

    it('labels a fenced code block with its language', () => {
        const container = render('```php\n<?php echo 1;\n```');

        expect(container.querySelector('pre code')?.className).toContain(
            'language-php',
        );
        expect(
            container.querySelector('pre code span[class^="hljs-"]'),
        ).not.toBeNull();
        expect(container.textContent).toContain('php');
    });

    it('ignores raw HTML in the source', () => {
        const container = render(
            '<script>alert(1)</script><div onclick="x()">hi</div>',
        );

        expect(container.querySelector('script')).toBeNull();
        expect(container.querySelector('div[onclick]')).toBeNull();
        expect(container.textContent).not.toContain('alert(1)');
    });

    it('renders a GFM table', () => {
        const container = render(
            '| Name | Price |\n| --- | --- |\n| Tea | 12 |',
        );

        expect(
            Array.from(container.querySelectorAll('thead th')).map(
                (cell) => cell.textContent,
            ),
        ).toEqual(['Name', 'Price']);
        expect(container.querySelector('tbody td')?.textContent).toBe('Tea');
    });
});
