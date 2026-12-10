/**
 * SEO fields of the services and projects forms. The record holds the default
 * language; each other language has its own texts and `noindex` switch. The
 * sharing image is shared by all languages.
 */
export type CatalogSeoValues = {
    seo_title: string;
    seo_description: string;
    noindex: boolean;
    og_image_media_id: string;
};

/** Switch of one extra language: `noindex:<code>` (kept apart from the text fields). */
type NoindexKey = `noindex:${string}`;

export type CatalogSeoState = CatalogSeoValues & Record<NoindexKey, boolean>;

export const CATALOG_SEO_FIELDS = [
    'seo_title',
    'seo_description',
    'noindex',
    'og_image_media_id',
];

type Texts = {
    seoTitle: string | null;
    seoDescription: string | null;
    noindex: boolean;
};

export function catalogSeoState(
    record: Texts & {
        ogImageMediaId: number | null;
        translations: Array<Texts & { locale: string }>;
    },
    extraLocales: string[],
): CatalogSeoState {
    const switches: Record<NoindexKey, boolean> = {};

    for (const code of extraLocales) {
        switches[`noindex:${code}`] =
            record.translations.find((item) => item.locale === code)?.noindex ??
            false;
    }

    return {
        ...switches,
        seo_title: record.seoTitle ?? '',
        seo_description: record.seoDescription ?? '',
        noindex: record.noindex,
        og_image_media_id:
            record.ogImageMediaId === null ? '' : String(record.ogImageMediaId),
    };
}

/**
 * Request payload: `translations.<code>.<field>` and `noindex:<code>` become
 * `translations[code][field]`.
 */
export function nestCatalogTranslations(
    data: Record<string, unknown>,
    extraLocales: string[],
) {
    const rest: Record<string, unknown> = {};
    const translations: Record<string, Record<string, string | boolean>> = {};

    for (const [key, value] of Object.entries(data)) {
        const text = /^translations\.([^.]+)\.(.+)$/.exec(key);
        const hidden = /^noindex:(.+)$/.exec(key);

        if (text !== null) {
            (translations[text[1]] ??= {})[text[2]] = String(value);
        } else if (hidden !== null) {
            (translations[hidden[1]] ??= {}).noindex = value === true;
        } else {
            rest[key] = value;
        }
    }

    return {
        ...rest,
        translations: Object.fromEntries(
            extraLocales.map((code) => [code, translations[code] ?? {}]),
        ),
    };
}
