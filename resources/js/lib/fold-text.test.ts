import { describe, expect, it } from 'vite-plus/test';
import { foldText } from './fold-text';

describe('foldText', () => {
    it('lowercases and removes diacritics', () => {
        expect(foldText('Użytkownicy')).toBe('uzytkownicy');
        expect(foldText('Strona GŁÓWNA')).toBe('strona glowna');
    });

    it('transliterates letters that NFD does not decompose', () => {
        expect(foldText('ŁĐÐØÆŒẞÞ')).toBe('lddoaeoessth');
    });
});
