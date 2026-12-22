/** Latin letters that Unicode NFD does not decompose into base + diacritic. */
const TRANSLITERATIONS: Record<string, string> = {
    ł: 'l',
    đ: 'd',
    ð: 'd',
    ø: 'o',
    æ: 'ae',
    œ: 'oe',
    ß: 'ss',
    þ: 'th',
};

/**
 * The form in which texts are compared: lowercase, without diacritics
 * (`Zażółć` → `zazolc`). Not meant to be shown to the user.
 */
export function foldText(value: string): string {
    return value
        .toLowerCase()
        .normalize('NFD')
        .replace(/\p{M}+/gu, '')
        .replace(/[łđðøæœßþ]/g, (letter) => TRANSLITERATIONS[letter] ?? '');
}
