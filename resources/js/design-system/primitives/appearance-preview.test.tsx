import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { AppearancePreview } from './appearance-preview';

describe('AppearancePreview', () => {
    it('scopes the theme and mode and hides the inert sample behind its label', () => {
        const markup = renderToStaticMarkup(
            <AppearancePreview theme="ocean" mode="dark" label="Ocean, dark">
                <button type="button">Write to us</button>
            </AppearancePreview>,
        );

        expect(markup).toContain('data-appearance-preview=""');
        expect(markup).toContain('data-theme="ocean"');
        expect(markup).toContain('data-mode="dark"');
        expect(markup).toContain('role="img"');
        expect(markup).toContain('aria-label="Ocean, dark"');
        expect(markup).toContain('inert=""');
    });
});
