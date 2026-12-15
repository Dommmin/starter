import { describe, expect, it } from 'vite-plus/test';
import { surfaceFor, syncSurface } from './page-resolver';

const pageNames = Object.keys(
    import.meta.glob(['../pages/**/*.tsx', '!../pages/**/*.test.tsx']),
).map((path) => path.slice('../pages/'.length, -'.tsx'.length));

describe('page layout groups', () => {
    it('assigns every page to a known layout group', () => {
        expect(pageNames.length).toBeGreaterThan(0);

        for (const name of pageNames) {
            expect(() => surfaceFor(name)).not.toThrow();
        }
    });

    it('uses the admin surface only for admin pages', () => {
        expect(surfaceFor('admin/index')).toBe('admin');
        expect(surfaceFor('settings/profile')).toBeNull();
        expect(surfaceFor('welcome')).toBeNull();
    });

    it('rejects a page outside every layout group', () => {
        expect(() => surfaceFor('dashboard')).toThrow(
            'No layout group for page: dashboard',
        );
    });
});

describe('syncSurface', () => {
    const root = document.documentElement;

    it('keeps the composition of the theme on public pages', () => {
        syncSurface('welcome', 'editorial');

        expect(root.dataset.surface).toBeUndefined();
        expect(root.dataset.direction).toBe('editorial');
    });

    it('removes the composition when entering the admin panel', () => {
        syncSurface('welcome', 'industrial');
        syncSurface('admin/index', 'industrial');

        expect(root.dataset.surface).toBe('admin');
        expect(root.dataset.direction).toBeUndefined();
    });

    it('restores the composition when leaving the admin panel', () => {
        syncSurface('admin/index', 'professional');
        syncSurface('welcome', 'professional');

        expect(root.dataset.surface).toBeUndefined();
        expect(root.dataset.direction).toBe('professional');
    });

    it('renders no attribute for the default composition', () => {
        syncSurface('welcome', 'editorial');
        syncSurface('welcome', 'default');

        expect(root.dataset.direction).toBeUndefined();
    });

    it('renders no attribute when the page shares no composition', () => {
        syncSurface('welcome', 'editorial');
        syncSurface('welcome');

        expect(root.dataset.direction).toBeUndefined();
    });
});
