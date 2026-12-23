import { afterEach, describe, expect, it } from 'vite-plus/test';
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
        syncSurface('welcome', 'editorial', undefined);

        expect(root.dataset.surface).toBeUndefined();
        expect(root.dataset.direction).toBe('editorial');
    });

    it('removes the composition when entering the admin panel', () => {
        syncSurface('welcome', 'industrial', undefined);
        syncSurface('admin/index', 'industrial', undefined);

        expect(root.dataset.surface).toBe('admin');
        expect(root.dataset.direction).toBeUndefined();
    });

    it('restores the composition when leaving the admin panel', () => {
        syncSurface('admin/index', 'professional', undefined);
        syncSurface('welcome', 'professional', undefined);

        expect(root.dataset.surface).toBeUndefined();
        expect(root.dataset.direction).toBe('professional');
    });

    it('renders no attribute for the default composition', () => {
        syncSurface('welcome', 'editorial', undefined);
        syncSurface('welcome', 'default', undefined);

        expect(root.dataset.direction).toBeUndefined();
    });

    it('renders no attribute when the page shares no composition', () => {
        syncSurface('welcome', 'editorial', undefined);
        syncSurface('welcome', undefined, undefined);

        expect(root.dataset.direction).toBeUndefined();
    });
});

describe('syncSurface and the custom css of the theme', () => {
    /** The element as app.blade.php prints it for the first page. */
    function printCustomCss(media: string): HTMLStyleElement {
        const element = document.createElement('style');
        element.id = 'theme-custom-css';
        element.media = media;
        document.head.append(element);

        return element;
    }

    afterEach(() => {
        document.getElementById('theme-custom-css')?.remove();
    });

    it('goes off on the way to a sign-in or account page and back on', () => {
        const element = printCustomCss('all');

        syncSurface('auth/login', 'default', false);
        expect(element.media).toBe('not all');

        syncSurface('welcome', 'default', true);
        expect(element.media).toBe('all');

        syncSurface('settings/profile', 'default', false);
        expect(element.media).toBe('not all');
    });

    it('comes on when the first page was a sign-in page', () => {
        const element = printCustomCss('not all');

        syncSurface('welcome', 'default', true);

        expect(element.media).toBe('all');
    });

    it('follows the page an error page replaces', () => {
        const element = printCustomCss('all');

        syncSurface('errors/show', 'default', false);
        expect(element.media).toBe('not all');

        syncSurface('errors/show', 'default', true);
        expect(element.media).toBe('all');
    });

    it('stays off in the panel whatever the page says', () => {
        const element = printCustomCss('all');

        syncSurface('admin/index', 'default', true);
        expect(element.media).toBe('not all');

        syncSurface('welcome', 'default', true);
        expect(element.media).toBe('all');
    });

    it('is off when the page does not say', () => {
        const element = printCustomCss('all');

        syncSurface('welcome', 'default', undefined);

        expect(element.media).toBe('not all');
    });

    it('needs no element', () => {
        syncSurface('welcome', 'default', true);

        expect(document.getElementById('theme-custom-css')).toBeNull();
    });
});
