/**
 * Hints for the SEO panel of the content editor. Lengths are character
 * approximations of what Google shows (it measures pixels and may rewrite
 * both texts), so they warn and never block saving.
 */

export const SEO_LIMITS = {
    titleMin: 30,
    titleMax: 60,
    descriptionMin: 120,
    descriptionMax: 160,
    descriptionMobileMax: 120,
    words: 300,
} as const;

export type SeoCheckId =
    | 'hidden'
    | 'titleLength'
    | 'descriptionMissing'
    | 'descriptionLength'
    | 'keywordMissing'
    | 'keywordInTitle'
    | 'keywordInDescription'
    | 'keywordInSlug'
    | 'keywordInContent'
    | 'contentLength'
    | 'image';

export type SeoCheck = { id: SeoCheckId; passed: boolean };

export type SeoAnalysisInput = {
    /** Title as it appears in the browser tab, with the site name. */
    documentTitle: string;
    description: string;
    slug: string;
    keyword: string;
    /** Plain text of the body; `null` when the page is built from sections. */
    text: string | null;
    noindex: boolean;
    hasImage: boolean;
};

export function truncate(value: string, max: number): string {
    return value.length <= max
        ? value
        : `${value.slice(0, max - 1).trimEnd()}…`;
}

/** Markdown source without its markup. */
export function markdownText(markdown: string): string {
    return markdown
        .replace(/```[\s\S]*?```/g, ' ')
        .replace(/!\[[^\]]*\]\([^)]*\)/g, ' ')
        .replace(/\[([^\]]*)\]\([^)]*\)/g, '$1')
        .replace(/\*\*|__|~~|`/g, '')
        .replace(/[#>*|]/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();
}

/** Text of a Tiptap document or one of its nodes. */
export function documentText(node: unknown): string {
    if (typeof node !== 'object' || node === null) {
        return '';
    }

    const { text, content } = node as { text?: unknown; content?: unknown };

    if (typeof text === 'string') {
        return text;
    }

    return Array.isArray(content)
        ? content.map(documentText).join(' ').replace(/\s+/g, ' ').trim()
        : '';
}

/**
 * First paragraph of the body: what the public page uses as the description
 * when the translation has none (the server's `summary`).
 */
export function firstParagraph(body: string | { content?: unknown }): string {
    if (typeof body === 'string') {
        const block = body
            .split(/\n\s*\n/)
            .map((part) => part.trim())
            .find((part) => !/^(#|>|```|\||!\[|[-*+] |\d+\. )/.test(part));

        return markdownText(block ?? '');
    }

    const nodes = Array.isArray(body.content) ? body.content : [];

    return (
        nodes
            .filter((node) => (node as { type?: unknown }).type === 'paragraph')
            .map(documentText)
            .find((text) => text !== '') ?? ''
    );
}

/** Lowercase words without diacritics, padded so a phrase matches whole words. */
function words(value: string): string {
    const folded = value
        .toLowerCase()
        .normalize('NFD')
        .replace(/\p{M}+/gu, '')
        .replace(/ł/g, 'l')
        .replace(/[^\p{L}\p{N}]+/gu, ' ')
        .trim();

    return ` ${folded} `;
}

export function analyzeSeo(input: SeoAnalysisInput): SeoCheck[] {
    const checks: SeoCheck[] = [];
    const add = (id: SeoCheckId, passed: boolean) =>
        checks.push({ id, passed });

    if (input.noindex) {
        add('hidden', false);
    }

    add(
        'titleLength',
        input.documentTitle.length >= SEO_LIMITS.titleMin &&
            input.documentTitle.length <= SEO_LIMITS.titleMax,
    );

    const description = input.description.trim();

    if (description === '') {
        add('descriptionMissing', false);
    } else {
        add(
            'descriptionLength',
            description.length >= SEO_LIMITS.descriptionMin &&
                description.length <= SEO_LIMITS.descriptionMax,
        );
    }

    const keyword = words(input.keyword);

    if (keyword.trim() === '') {
        add('keywordMissing', false);
    } else {
        add('keywordInTitle', words(input.documentTitle).includes(keyword));
        add('keywordInDescription', words(description).includes(keyword));
        add('keywordInSlug', words(input.slug).includes(keyword));

        if (input.text !== null) {
            add('keywordInContent', words(input.text).includes(keyword));
        }
    }

    if (input.text !== null) {
        add(
            'contentLength',
            input.text.split(/\s+/).filter(Boolean).length >= SEO_LIMITS.words,
        );
    }

    add('image', input.hasImage);

    return checks;
}
