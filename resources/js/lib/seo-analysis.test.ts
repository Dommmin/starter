import { describe, expect, it } from 'vite-plus/test';
import {
    analyzeSeo,
    documentText,
    firstParagraph,
    markdownText,
    truncate,
    type SeoAnalysisInput,
} from './seo-analysis';

const input: SeoAnalysisInput = {
    documentTitle: 'Strony internetowe dla małych firm - Studio',
    description: `Strony internetowe dla firm. ${'a'.repeat(100)}`,
    slug: 'strony-internetowe',
    keyword: 'Strony internetowe',
    text: `strony internetowe ${'słowo '.repeat(300)}`,
    noindex: false,
    hasImage: true,
};

const failed = (overrides: Partial<SeoAnalysisInput>) =>
    analyzeSeo({ ...input, ...overrides })
        .filter((check) => !check.passed)
        .map((check) => check.id);

describe('analyzeSeo', () => {
    it('passes a complete page', () => {
        expect(failed({})).toEqual([]);
    });

    it('matches the keyword in a slug without Polish letters', () => {
        expect(
            failed({ keyword: 'żółte łódki', slug: 'zolte-lodki' }),
        ).not.toContain('keywordInSlug');
    });

    it('matches whole words only', () => {
        expect(failed({ keyword: 'stron' })).toContain('keywordInTitle');
    });

    it('reports a missing description and keyword', () => {
        expect(failed({ description: '', keyword: '' })).toEqual([
            'descriptionMissing',
            'keywordMissing',
        ]);
    });

    it('warns about a hidden page', () => {
        expect(failed({ noindex: true })).toEqual(['hidden']);
    });

    it('skips content checks of a page built from sections', () => {
        const ids = analyzeSeo({ ...input, text: null }).map(({ id }) => id);

        expect(ids).not.toContain('contentLength');
        expect(ids).not.toContain('keywordInContent');
    });
});

describe('content text', () => {
    it('drops markdown markup and image addresses', () => {
        expect(
            markdownText('# Title\n![x](media:1) [link](https://a.pl)'),
        ).toBe('Title link');
    });

    it('reads the text of a document', () => {
        expect(
            documentText({
                type: 'doc',
                content: [
                    {
                        type: 'paragraph',
                        content: [{ type: 'text', text: 'Hello' }],
                    },
                ],
            }),
        ).toBe('Hello');
    });

    it('takes the first paragraph, not the headings above it', () => {
        expect(firstParagraph('# Title\n\n- item\n\nFirst **one**.')).toBe(
            'First one.',
        );
    });

    it('cuts long text with an ellipsis', () => {
        expect(truncate('abcdef', 4)).toBe('abc…');
    });
});
