import type { ReactNode } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vite-plus/test';
import { ArticleNeighbours } from './article-neighbours';
import { ArticleSeriesBox } from './article-series-box';
import { RelatedArticles } from './related-articles';

function render(node: ReactNode): HTMLElement {
    const container = document.createElement('div');
    container.innerHTML = renderToStaticMarkup(node);

    return container;
}

describe('article extras', () => {
    it('names the series, marks the current part and links the others', () => {
        const container = render(
            <ArticleSeriesBox
                title="Docker"
                parts={[
                    {
                        part: 1,
                        partLabel: 'Part 1',
                        title: 'Images',
                        url: '/articles/images',
                        isCurrent: false,
                    },
                    {
                        part: 2,
                        partLabel: 'Part 2',
                        title: 'Volumes',
                        url: '/articles/volumes',
                        isCurrent: true,
                    },
                ]}
            />,
        );
        const heading = container.querySelector('h2');

        expect(heading?.textContent).toBe('Docker');
        expect(
            container.querySelector('nav')?.getAttribute('aria-labelledby'),
        ).toBe(heading?.id);
        expect(container.querySelectorAll('a')).toHaveLength(1);
        expect(
            container.querySelector('[aria-current="page"]')?.textContent,
        ).toBe('Volumes');
    });

    it('renders nothing without related or neighbouring articles', () => {
        expect(
            renderToStaticMarkup(
                <>
                    <RelatedArticles title="Related" items={[]} />
                    <ArticleNeighbours label="More" />
                </>,
            ),
        ).toBe('');
    });
});
