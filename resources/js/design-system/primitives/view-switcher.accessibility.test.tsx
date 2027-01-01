import type { ReactNode } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vite-plus/test';
import { ViewSwitcher } from './view-switcher';

const items = [
    { value: 'living', label: 'Living', content: <p>South facing.</p> },
    { value: 'bath', label: 'Bath', content: <p>Stone and oak.</p> },
];

function render(node: ReactNode): HTMLElement {
    const container = document.createElement('div');
    container.innerHTML = renderToStaticMarkup(node);

    return container;
}

describe('ViewSwitcher', () => {
    it('works from the server HTML: native radios in one group, every view present', () => {
        const container = render(
            <ViewSwitcher label="Choose a room" items={items} />,
        );
        const radios = [
            ...container.querySelectorAll<HTMLInputElement>(
                'input[type="radio"]',
            ),
        ];

        expect(container.querySelector('legend')?.textContent).toBe(
            'Choose a room',
        );
        expect(new Set(radios.map((radio) => radio.name)).size).toBe(1);
        expect(radios.map((radio) => radio.checked)).toEqual([true, false]);
        expect(
            [...container.querySelectorAll('label')].map((label) => [
                label.textContent,
                label.htmlFor,
            ]),
        ).toEqual([
            ['Living', radios[0].id],
            ['Bath', radios[1].id],
        ]);
        expect(container.textContent).toContain('Stone and oak.');
    });

    it('shows each view only for its own radio', () => {
        const container = render(
            <ViewSwitcher label="Choose a room" items={items} />,
        );

        for (const group of container.querySelectorAll('input')) {
            // The panel is a sibling of its radio alone, so `peer-checked`
            // cannot reveal the views of the other options.
            const own = group.parentElement;
            expect(own?.querySelectorAll('input')).toHaveLength(1);
            expect(own?.querySelector('[data-slot="view"]')).not.toBeNull();
        }
    });
});
