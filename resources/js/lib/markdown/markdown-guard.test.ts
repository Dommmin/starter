import { describe, expect, it } from 'vite-plus/test';
import { canEditVisually } from './markdown-guard';

describe('canEditVisually', () => {
    it('accepts every construct of the visual schema', () => {
        const markdown = [
            '# Naglowek',
            '',
            '## Podtytul',
            '',
            'Tekst **pogrubiony**, *kursywa*, ~~przekreslony~~, `kod` i',
            '[link](https://example.com) oraz [mail](mailto:hi@example.com).',
            '',
            '- a',
            '  - b',
            '',
            '1. x',
            '   1. y',
            '',
            '> cytat',
            '> druga linia',
            '',
            '---',
            '',
            '```php',
            '<?php echo 1;',
            '```',
            '',
            '![alt](media:12)',
            '',
            'a  ',
            'b',
        ].join('\n');

        expect(canEditVisually(markdown)).toEqual({ ok: true });
    });

    it('accepts an empty body', () => {
        expect(canEditVisually('')).toEqual({ ok: true });
        expect(canEditVisually('\n\n')).toEqual({ ok: true });
    });

    it('accepts alt text with brackets', () => {
        expect(canEditVisually('![a \\]b](media:3)')).toEqual({ ok: true });
    });

    it('blocks a table', () => {
        const markdown = '| a | b |\n| --- | --- |\n| 1 | 2 |\n';

        expect(canEditVisually(markdown)).toEqual({
            ok: false,
            reason: 'table',
        });
    });

    it('blocks raw HTML, block and inline', () => {
        expect(canEditVisually('<div class="x">surowy</div>')).toEqual({
            ok: false,
            reason: 'html',
        });
        expect(canEditVisually('tekst <em>em</em> dalej')).toEqual({
            ok: false,
            reason: 'html',
        });
    });

    it('blocks a footnote, reference and definition', () => {
        expect(canEditVisually('Tekst[^1]\n\n[^1]: przypis\n')).toEqual({
            ok: false,
            reason: 'footnote',
        });
    });

    it('blocks a link outside the allowlist', () => {
        expect(canEditVisually('[klik](javascript:alert(1))')).toEqual({
            ok: false,
            reason: 'link',
        });
        expect(canEditVisually('[klik](/foo)')).toEqual({
            ok: false,
            reason: 'link',
        });
    });

    it('blocks an image addressed by URL', () => {
        expect(canEditVisually('![alt](https://example.com/a.png)')).toEqual({
            ok: false,
            reason: 'image',
        });
    });

    it('blocks a table nested in a list item', () => {
        const markdown = '- element\n\n  | a | b |\n  | --- | --- |\n';

        expect(canEditVisually(markdown)).toEqual({
            ok: false,
            reason: 'table',
        });
    });

    /**
     * The round trip is compared as text on purpose: the visual mode may not
     * rewrite the stored source unnoticed. These sources lose nothing, but
     * the editor would store them in another notation, so they stay in the
     * source mode until the owner decides otherwise.
     */
    it('blocks sources the round trip rewrites without losing content', () => {
        expect(canEditVisually('* a\n* b')).toEqual({
            ok: false,
            reason: 'roundtrip',
        });
        expect(canEditVisually('- [ ] zadanie')).toEqual({
            ok: false,
            reason: 'roundtrip',
        });
        expect(canEditVisually('Cena: 5 * 3 = 15, a_b_c')).toEqual({
            ok: false,
            reason: 'roundtrip',
        });
        expect(canEditVisually('Odwiedz https://example.com teraz')).toEqual({
            ok: false,
            reason: 'roundtrip',
        });
    });
});
