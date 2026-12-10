import { describe, expect, it } from 'vitest';
import { bindShortWords, bindShortWordsIn } from './short-words';

const NBSP = '\u00A0';

describe('bindShortWords', () => {
    it('binds one-letter words to the following word', () => {
        expect(bindShortWords('Projektuje architekturę i integracje')).toBe(
            `Projektuje architekturę i${NBSP}integracje`,
        );
        expect(bindShortWords('W piątek o 40% mniej')).toBe(
            `W${NBSP}piątek o${NBSP}40% mniej`,
        );
    });

    it('binds consecutive one-letter words', () => {
        expect(bindShortWords('kawa i w domu')).toBe(
            `kawa i${NBSP}w${NBSP}domu`,
        );
    });

    it('leaves longer words, word endings and trailing letters alone', () => {
        expect(bindShortWords('do domu, radio gra')).toBe('do domu, radio gra');
        expect(bindShortWords('plan A')).toBe('plan A');
    });

    it('passes non-string children through', () => {
        const node = { a: 1 };

        expect(bindShortWordsIn(node)).toBe(node);
        expect(bindShortWordsIn('z nami')).toBe(`z${NBSP}nami`);
    });
});
