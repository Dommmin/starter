import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { MapEmbed } from './map-embed';

vi.mock('@/i18n', () => ({
    useTranslation: () => ({ t: (key: string) => key }),
}));

Object.assign(globalThis, { IS_REACT_ACT_ENVIRONMENT: true });

const roots: Root[] = [];

async function render(node: React.ReactNode): Promise<HTMLElement> {
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    roots.push(root);
    await act(async () => root.render(node));

    return container;
}

afterEach(() => {
    roots.splice(0).forEach((root) => act(() => root.unmount()));
    document.body.innerHTML = '';
});

describe('MapEmbed', () => {
    it('loads no frame until asked and always offers a direct link', async () => {
        const view = await render(
            <MapEmbed latitude={52.229676} longitude={21.012229} label="Map" />,
        );

        expect(view.querySelector('iframe')).toBeNull();
        expect(view.querySelector('figcaption a')?.getAttribute('href')).toBe(
            'https://www.openstreetmap.org/?mlat=52.229676&mlon=21.012229#map=17/52.229676/21.012229',
        );

        await act(async () => view.querySelector('button')?.click());

        const frame = view.querySelector('iframe');
        expect(frame?.getAttribute('title')).toBe('Map');
        expect(frame?.getAttribute('src')).toBe(
            'https://www.openstreetmap.org/export/embed.html?bbox=21.000229,52.223676,21.024229,52.235676&layer=mapnik&marker=52.229676,21.012229',
        );
    });

    it.each([
        [91, 0],
        [0, 181],
        [Number.NaN, 10],
    ])('renders nothing for %s, %s', async (latitude, longitude) => {
        const view = await render(
            <MapEmbed latitude={latitude} longitude={longitude} label="Map" />,
        );

        expect(view.innerHTML).toBe('');
    });
});
