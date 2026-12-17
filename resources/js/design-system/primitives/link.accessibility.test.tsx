import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { Link } from './link';

vi.mock('@inertiajs/react', () => ({
    Link: ({
        children,
        href,
        className,
    }: {
        children: ReactNode;
        href: string;
        className?: string;
    }) => (
        <a data-inertia-link="" href={href} className={className}>
            {children}
        </a>
    ),
    router: { on: () => () => {} },
}));

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

const mountedRoots: Root[] = [];

async function render(node: ReactNode): Promise<HTMLElement> {
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    mountedRoots.push(root);

    await act(async () => {
        root.render(node);
    });

    return container;
}

afterEach(async () => {
    await act(async () => {
        mountedRoots.splice(0).forEach((root) => root.unmount());
    });
    document.body.replaceChildren();
});

describe('Link href', () => {
    it.each(['mailto:office@example.com', 'tel:+48123456789', '#team'])(
        'leaves %s to the browser',
        async (href) => {
            const container = await render(<Link href={href}>Contact</Link>);
            const link = container.querySelector('a');

            expect(link?.getAttribute('href')).toBe(href);
            expect(link?.hasAttribute('data-inertia-link')).toBe(false);
        },
    );

    it('visits a page of the site through Inertia', async () => {
        const container = await render(<Link href="/services">Services</Link>);

        expect(
            container.querySelector('a')?.hasAttribute('data-inertia-link'),
        ).toBe(true);
    });
});
