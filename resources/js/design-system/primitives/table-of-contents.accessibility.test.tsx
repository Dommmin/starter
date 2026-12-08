import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { renderToStaticMarkup } from 'react-dom/server';
import { afterEach, describe, expect, it } from 'vite-plus/test';
import { TableOfContents } from './table-of-contents';

let root: Root | null = null;

function mount(headings: string[], body: string): HTMLElement {
    (
        globalThis as { IS_REACT_ACT_ENVIRONMENT?: boolean }
    ).IS_REACT_ACT_ENVIRONMENT = true;

    document.body.innerHTML = `<div id="toc"></div><div id="article-body">${body}</div>`;
    const container = document.getElementById('toc') as HTMLElement;

    act(() => {
        root = createRoot(container);
        root.render(
            <TableOfContents
                label="Contents"
                containerId="article-body"
                headings={headings}
            />,
        );
    });

    return container;
}

const links = (container: HTMLElement) =>
    Array.from(container.querySelectorAll('a')).map((link) =>
        link.getAttribute('href'),
    );

afterEach(() => {
    act(() => root?.unmount());
    root = null;
    document.body.innerHTML = '';
});

describe('TableOfContents', () => {
    it('shows the titles without links in the server markup', () => {
        const html = renderToStaticMarkup(
            <TableOfContents
                label="Contents"
                containerId="article-body"
                headings={['One', 'Two', 'Three']}
            />,
        );

        expect(html).toContain('Three');
        expect(html).not.toContain('<a');
    });

    it('links each title to its heading, also repeated ones', () => {
        const container = mount(
            ['One', 'Same', 'Same'],
            '<h2 id="one">One</h2><h2>Same</h2><h2>Same</h2>',
        );

        expect(links(container)).toEqual(['#one', '#section-2', '#section-3']);
        expect(document.getElementById('section-3')?.tagName).toBe('H2');
    });

    it('keeps plain titles when the body has another set of headings', () => {
        const container = mount(['One', 'Two', 'Three'], '<h2>One</h2>');

        expect(links(container)).toEqual([]);
        expect(container.textContent).toContain('Three');
    });

    it('ignores the heading markdown adds above its footnotes', () => {
        const container = mount(
            ['One', 'Two', 'Three'],
            '<h2>One</h2><h2>Two</h2><h2>Three</h2><section data-footnotes><h2 id="footnote-label">Footnotes</h2></section>',
        );

        expect(links(container)).toEqual([
            '#section-1',
            '#section-2',
            '#section-3',
        ]);
    });

    it('scrolls to a shared section address once its id exists', () => {
        const scrolled: string[] = [];
        Element.prototype.scrollIntoView = function (this: Element) {
            scrolled.push(this.id);
        };
        window.location.hash = '#section-2';

        mount(
            ['One', 'Two', 'Three'],
            '<h2>One</h2><h2>Two</h2><h2>Three</h2>',
        );
        window.location.hash = '';

        expect(scrolled).toEqual(['section-2']);
    });

    it('leaves out an empty heading and keeps the others in place', () => {
        const container = mount(
            ['One', '', 'Three'],
            '<h2>One</h2><h2></h2><h2>Three</h2>',
        );

        expect(container.querySelectorAll('li')).toHaveLength(2);
        expect(links(container)).toEqual(['#section-1', '#section-3']);
    });

    it('renders nothing without headings', () => {
        expect(
            renderToStaticMarkup(
                <TableOfContents
                    label="Contents"
                    containerId="article-body"
                    headings={[]}
                />,
            ),
        ).toBe('');
    });
});
