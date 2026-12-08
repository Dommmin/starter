import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it, vi } from 'vite-plus/test';
import { ArticleCta } from './article-cta';

// An Inertia visit shows a non-Inertia response (e.g. a file) in a modal.
vi.mock('@inertiajs/react', () => ({
    Link: ({ href }: { href: string }) => <a href={href} data-inertia />,
}));

function render(url: string): HTMLElement {
    const container = document.createElement('div');
    container.innerHTML = renderToStaticMarkup(
        <ArticleCta
            title="Offer"
            text={'First line\nSecond line'}
            buttonLabel="Download"
            url={url}
        />,
    );

    return container;
}

describe('ArticleCta', () => {
    it('opens any address with the browser, so files work too', () => {
        const link = render('/storage/offer.pdf').querySelector('a');

        expect(link?.getAttribute('href')).toBe('/storage/offer.pdf');
        expect(link?.hasAttribute('data-inertia')).toBe(false);
    });

    it('keeps the line breaks of the text', () => {
        expect(render('/go').querySelector('p')?.className).toContain(
            'whitespace-pre-line',
        );
    });
});
