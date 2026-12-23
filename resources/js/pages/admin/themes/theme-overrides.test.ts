import { describe, expect, it } from 'vite-plus/test';
import colors from './theme-colors.fixture.json';
import { hexOf, OVERLAY, parseOverride } from './theme-overrides';

/** ThemeColorValuesTest.php reads the same file, so both sides agree. */
describe('colours of an override', () => {
    it.each(Object.entries(colors.opaque))('reads %s as %s', (value, hex) => {
        expect(parseOverride('--accent', value)).not.toBeNull();
        expect(hexOf(value)).toBe(hex);
    });

    it.each(colors.translucent)('takes %s for the overlay only', (value) => {
        expect(parseOverride(OVERLAY, value)).toBe(value);
        expect(parseOverride('--accent', value)).toBeNull();
        expect(hexOf(value)).toBeNull();
    });

    it.each(colors.refused)('refuses %s', (value) => {
        expect(parseOverride(OVERLAY, value)).toBeNull();
        expect(parseOverride('--accent', value)).toBeNull();
        expect(hexOf(value)).toBeNull();
    });
});
