import { afterEach, describe, expect, it } from 'vite-plus/test';
import { contactLinkToOpen } from '@/lib/contact-link';

function click(
    html: string,
    init: MouseEventInit = {},
    path = '/oferta',
): string | null {
    window.history.replaceState(null, '', path);
    document.body.innerHTML = html;
    let result: string | null = null;
    const target = document.querySelector('a span') as Element;
    const listener = (event: Event) => {
        result = contactLinkToOpen(event as MouseEvent);
        event.preventDefault();
    };
    document.addEventListener('click', listener, {
        once: true,
        capture: true,
    });
    target.dispatchEvent(
        new MouseEvent('click', { bubbles: true, cancelable: true, ...init }),
    );

    return result;
}

const link = (href: string, attributes = '') =>
    `<a href="${href}" ${attributes}><span>Contact</span></a>`;

describe('contactLinkToOpen', () => {
    afterEach(() => {
        document.body.innerHTML = '';
        window.history.replaceState(null, '', '/');
    });

    it.each(['/#contact', '/en#contact', '#contact'])(
        'opens the dialog for %s on a page without the form',
        (href) => {
            expect(click(link(href))).toContain('#contact');
        },
    );

    it('leaves scrolling alone when the form is on this page', () => {
        const html = `${link('/#contact')}<section id="contact"></section>`;

        expect(click(html, {}, '/')).toBeNull();
    });

    it.each([
        ['another anchor', link('/#faq')],
        ['an anchor of another page', link('/about#contact')],
        ['another site', link('https://example.com/#contact')],
        ['a link opening a new tab', link('/#contact', 'target="_blank"')],
    ])('ignores %s', (_, html) => {
        expect(click(html)).toBeNull();
    });

    it('ignores a click that asks for a new tab', () => {
        expect(click(link('/#contact'), { metaKey: true })).toBeNull();
    });
});
