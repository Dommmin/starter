import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { useSpaLinks } from './use-spa-links';

const { visit, prefetch } = vi.hoisted(() => ({
    visit: vi.fn(),
    prefetch: vi.fn(),
}));

vi.mock('@inertiajs/react', () => ({ router: { visit, prefetch } }));

function Content({ html }: { html: string }) {
    useSpaLinks();

    return <div dangerouslySetInnerHTML={{ __html: html }} />;
}

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });
const { happyDOM } = window as unknown as {
    happyDOM: {
        setURL: (url: string) => void;
        settings: {
            navigation: {
                disableMainFrameNavigation: boolean;
                disableFallbackToSetURL: boolean;
            };
        };
    };
};
// The default `about:blank` cannot resolve a relative address.
happyDOM.setURL('https://example.test/oferta');
// happy-dom follows a link while the click is still bubbling; a browser waits.
happyDOM.settings.navigation.disableMainFrameNavigation = true;
happyDOM.settings.navigation.disableFallbackToSetURL = true;

let root: Root;

function renderLink(attributes: string): Element {
    const container = document.body.appendChild(document.createElement('div'));

    act(() => {
        root = createRoot(container);
        root.render(
            <Content html={`<a ${attributes}><strong>Link</strong></a>`} />,
        );
    });

    return container.querySelector('strong')!;
}

function click(element: Element, init: MouseEventInit = {}) {
    element.dispatchEvent(
        new MouseEvent('click', { bubbles: true, cancelable: true, ...init }),
    );
}

function hover(element: Element) {
    element.dispatchEvent(new MouseEvent('mouseover', { bubbles: true }));
    vi.advanceTimersByTime(75);
}

describe('useSpaLinks', () => {
    beforeEach(() => {
        vi.useFakeTimers();
    });

    afterEach(() => {
        act(() => root.unmount());
        document.body.replaceChildren();
        vi.useRealTimers();
        vi.clearAllMocks();
    });

    it.each(['/projekty', 'https://example.test/projekty'])(
        'visits %s through Inertia',
        (href) => {
            click(renderLink(`href="${href}"`));

            expect(visit).toHaveBeenCalledWith('/projekty');
        },
    );

    it('prefetches an internal link the pointer rests on', () => {
        hover(renderLink('href="/projekty"'));

        expect(prefetch).toHaveBeenCalledWith(
            '/projekty',
            { method: 'get' },
            { cacheFor: '30s' },
        );
    });

    it.each([
        'href="https://laravel.com/docs"',
        'href="mailto:biuro@example.com"',
        'href="#kontakt"',
        'href="/projekty" target="_blank"',
        'href="/projekty" download',
        'href="/en" data-full-reload',
        'href="/storage/media/oferta"',
        'href="/oferta.pdf"',
        'href="/en/newsletter-subscriptions/1/unsubscribe?signature=x"',
        'href="/admin/pages"',
        'href="/settings/security"',
    ])('leaves <a %s> to the browser', (attributes) => {
        const link = renderLink(attributes);

        hover(link);
        click(link);

        expect(visit).not.toHaveBeenCalled();
        expect(prefetch).not.toHaveBeenCalled();
    });

    it('lets a modified click open a new tab', () => {
        click(renderLink('href="/projekty"'), { metaKey: true });

        expect(visit).not.toHaveBeenCalled();
    });
});
