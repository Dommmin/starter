import { describe, expect, it } from 'vite-plus/test';
import {
    documentPayload,
    isBodyKey,
    parseDocument,
    serializeDocument,
    withBodies,
} from './form-values';

const filled = {
    type: 'doc',
    content: [{ type: 'paragraph', content: [{ type: 'text', text: 'Hi' }] }],
};

describe('project form values', () => {
    it('recognises body keys only', () => {
        expect(isBodyKey('body')).toBe(true);
        expect(isBodyKey('body:pl')).toBe(true);
        expect(isBodyKey('translations.pl.name')).toBe(false);
    });

    it('round-trips a document and falls back to an empty one', () => {
        expect(parseDocument(serializeDocument(filled))).toEqual(filled);
        expect(parseDocument(serializeDocument(null))).toEqual({
            type: 'doc',
            content: [],
        });
        expect(parseDocument('"text"')).toEqual({ type: 'doc', content: [] });
    });

    it('sends an empty document as null', () => {
        expect(documentPayload(serializeDocument(null))).toBeNull();
        expect(
            documentPayload(
                serializeDocument({
                    type: 'doc',
                    content: [{ type: 'paragraph' }],
                }),
            ),
        ).toBeNull();
        expect(documentPayload(serializeDocument(filled))).toEqual(filled);
    });

    it('places each body where the request expects it', () => {
        const payload = withBodies(
            {
                name: 'Loft',
                translations: { pl: { name: 'Poddasze' }, de: {} },
            },
            { en: serializeDocument(filled), pl: serializeDocument(filled) },
            'en',
            ['pl', 'de'],
        );

        expect(payload).toEqual({
            name: 'Loft',
            body: filled,
            translations: {
                pl: { name: 'Poddasze', body: filled },
                de: { body: null },
            },
        });
    });
});
