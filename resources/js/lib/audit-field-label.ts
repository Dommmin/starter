import type { TranslationFunction } from '@/i18n';

/** Field names known to the catalog; other fields are shown as recorded. */
const FIELD_LABELS = 'admin.revisions.diff.fields';

/** A translated field is recorded as `{locale}.{field}`, e.g. `pl.title`. */
const LOCALE_PREFIX = /^([a-z]{2})\.(.+)$/;

/**
 * Label of a recorded audit field in the reader's language: `name` → “Name”,
 * `pl.title` → “Title (PL)”. A field the catalog does not know is shown as
 * recorded.
 */
export function auditFieldLabel(t: TranslationFunction, field: string): string {
    const match = LOCALE_PREFIX.exec(field);
    const name = match ? match[2] : field;
    const key = `${FIELD_LABELS}.${name}`;
    const label = t(key);

    if (label === key) {
        return field;
    }

    return match ? `${label} (${match[1].toUpperCase()})` : label;
}
