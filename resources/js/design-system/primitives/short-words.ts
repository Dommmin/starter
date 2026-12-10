/**
 * Keep one-letter words with the word that follows them, so a line never
 * ends on a lone conjunction or preposition ("i", "w", "z", "o", "a", "u").
 * Polish typesetting requires it; in other languages the non-breaking space
 * after a one-letter word ("a", "I") is harmless.
 */
const SHORT_WORD = /(?<=^|[\s\u00A0(\u201E\u00AB])([aiouwz])[ \t]+(?=\S)/giu;

export function bindShortWords(text: string): string {
    return text.replace(SHORT_WORD, '$1\u00A0');
}

/** `bindShortWords` for plain-string children; other nodes pass through. */
export function bindShortWordsIn<T>(children: T): T | string {
    return typeof children === 'string' ? bindShortWords(children) : children;
}
