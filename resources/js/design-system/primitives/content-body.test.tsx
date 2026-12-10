import { renderToString } from 'react-dom/server';
import { beforeAll, describe, expect, it } from 'vite-plus/test';
import { ContentBody, preloadMarkdownContent } from './content-body';

const labels = { copy: 'Copy', copied: 'Copied' };

function render(props: {
    bodyHtml: string | null;
    bodyMarkdown: string | null;
}): HTMLElement {
    const container = document.createElement('div');
    container.innerHTML = renderToString(
        <ContentBody {...props} labels={labels} />,
    );

    return container;
}

describe('ContentBody', () => {
    // Loading the renderer transforms react-markdown and the rehype chain,
    // which the page resolver does before a markdown page renders.
    beforeAll(async () => {
        await preloadMarkdownContent();
    }, 30_000);

    it('renders markdown when the body was stored as markdown', () => {
        const container = render({ bodyHtml: null, bodyMarkdown: '## O nas' });

        expect(container.querySelector('h2')?.id).toBe('o-nas');
        expect(container.querySelector('h2')?.textContent).toBe('O\u00A0nas');
    });

    it('renders the server HTML when the body is a Tiptap document', () => {
        const container = render({
            bodyHtml: '<p>Hello</p>',
            bodyMarkdown: null,
        });

        expect(container.querySelector('p')?.textContent).toBe('Hello');
        expect(container.querySelector('h2')).toBeNull();
    });

    it('falls back to the HTML for a blank markdown body', () => {
        const container = render({
            bodyHtml: '<p>Hello</p>',
            bodyMarkdown: '  ',
        });

        expect(container.querySelector('p')?.textContent).toBe('Hello');
    });
});
