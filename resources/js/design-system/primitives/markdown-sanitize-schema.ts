import { defaultSchema } from 'rehype-sanitize';

type Schema = typeof defaultSchema;

/**
 * Sanitize schema of the markdown renderer. No raw HTML reaches the tree
 * (`react-markdown` runs without `rehype-raw`), and this schema is the
 * second gate: links keep only `http`, `https` and `mailto`, `className`
 * and `id` survive so heading anchors and `highlight.js` token classes stay,
 * and `img` may carry `data-media-id` (a DAM reference, never an address).
 *
 * `clobberPrefix` is cleared so heading ids stay exactly as `rehype-slug`
 * produced them; the default `user-content-` prefix would break every
 * in-page anchor link. Content is authored in the admin, not by visitors.
 *
 * `rehype-sanitize` shallow-merges the passed schema over `defaultSchema`,
 * so each nested collection is spread explicitly.
 */
export const markdownSanitizeSchema: Schema = {
    ...defaultSchema,
    clobberPrefix: '',
    protocols: {
        ...defaultSchema.protocols,
        href: ['http', 'https', 'mailto'],
    },
    attributes: {
        ...defaultSchema.attributes,
        '*': [
            ...(defaultSchema.attributes?.['*'] ?? []),
            'className',
            'ariaHidden',
            'ariaLabel',
            'tabIndex',
        ],
        a: [...(defaultSchema.attributes?.a ?? []), 'name', 'target', 'rel'],
        img: [...(defaultSchema.attributes?.img ?? []), 'dataMediaId'],
    },
};
