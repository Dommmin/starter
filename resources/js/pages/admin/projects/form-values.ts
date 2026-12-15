import type { FormDataConvertible } from '@inertiajs/core';
import type { RichTextDocument } from '@/design-system/primitives';

/** Form key of the body of an extra language: `body:<code>`. */
export type TranslatedBodyKey = `body:${string}`;
export type BodyKey = 'body' | TranslatedBodyKey;

export const EMPTY_DOCUMENT: RichTextDocument = { type: 'doc', content: [] };

export function isBodyKey(key: string): key is BodyKey {
    return key === 'body' || key.startsWith('body:');
}

/** Bodies are kept serialised in the form state (Inertia needs JSON-convertible data). */
export function serializeDocument(document: unknown): string {
    return JSON.stringify(document ?? EMPTY_DOCUMENT);
}

export function parseDocument(serialized: string): RichTextDocument {
    const parsed: unknown = JSON.parse(serialized);

    return typeof parsed === 'object' &&
        parsed !== null &&
        'type' in parsed &&
        parsed.type === 'doc'
        ? (parsed as RichTextDocument)
        : EMPTY_DOCUMENT;
}

/** A document with nothing but empty paragraphs is sent as "no content". */
export function documentPayload(serialized: string): FormDataConvertible {
    const isEmpty = (parseDocument(serialized).content ?? []).every(
        (node) =>
            node.type === 'paragraph' && (node.content ?? []).length === 0,
    );
    const document: FormDataConvertible = JSON.parse(serialized);

    return isEmpty ? null : document;
}

/**
 * Moves the serialised bodies of a nested payload to where the request
 * expects them: `body` and `translations.<code>.body`, parsed.
 */
export function withBodies<
    Payload extends { translations: Record<string, Record<string, unknown>> },
>(
    payload: Payload,
    bodies: Record<string, string>,
    defaultLocale: string,
    extraLocales: string[],
) {
    const translations: Record<string, Record<string, unknown>> = {};

    for (const code of extraLocales) {
        translations[code] = {
            ...payload.translations[code],
            body: documentPayload(bodies[code] ?? serializeDocument(null)),
        };
    }

    return {
        ...payload,
        body: documentPayload(bodies[defaultLocale] ?? serializeDocument(null)),
        translations,
    };
}
