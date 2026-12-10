import { cn } from '@/lib/utils';

/**
 * Internal typography for rendered markdown: headings 1–6, GFM tables, fenced
 * code blocks with `highlight.js` token classes, quotes, lists, links and DAM
 * pictures. Kept apart from `richTextTypography`, so the look of published
 * Tiptap content does not change. Not part of the public DS API.
 */
export const markdownTypography = cn(
    'text-base leading-7 text-pretty break-words text-foreground',
    '[&>*+*]:mt-4',
    '[&_h1]:font-heading [&_h1]:text-balance [&_h2]:font-heading [&_h2]:text-balance [&_h3]:text-balance',
    '[&_h1]:text-3xl [&_h1]:leading-tight [&_h1]:font-semibold [&_h1]:tracking-tight',
    '[&_h2]:text-2xl [&_h2]:leading-tight [&_h2]:font-semibold [&_h2]:tracking-tight',
    '[&_h3]:text-xl [&_h3]:leading-snug [&_h3]:font-semibold',
    '[&_h4]:text-lg [&_h4]:leading-snug [&_h4]:font-semibold',
    '[&_h5]:text-base [&_h5]:font-semibold',
    '[&_h6]:text-sm [&_h6]:font-semibold [&_h6]:text-muted-foreground',
    '[&_ul]:list-disc [&_ul]:pl-6',
    '[&_ol]:list-decimal [&_ol]:pl-6',
    '[&_li]:mt-1 [&_li>p]:mt-0',
    '[&_blockquote]:border-l-4 [&_blockquote]:border-border [&_blockquote]:pl-4 [&_blockquote]:text-muted-foreground [&_blockquote]:italic',
    '[&_code]:rounded-sm [&_code]:bg-muted [&_code]:px-1 [&_code]:py-0.5 [&_code]:font-mono [&_code]:text-sm',
    '[&_pre]:overflow-x-auto [&_pre]:rounded-md [&_pre]:border [&_pre]:border-border-subtle [&_pre]:bg-surface-subtle [&_pre]:p-4 [&_pre]:font-mono [&_pre]:text-sm [&_pre]:leading-6',
    '[&_pre_code]:bg-transparent [&_pre_code]:p-0 [&_pre_code]:text-inherit',
    '[&_a]:text-primary [&_a]:underline [&_a]:underline-offset-4 [&_a:hover]:no-underline',
    '[&_.heading-anchor]:text-inherit [&_.heading-anchor]:no-underline [&_.heading-anchor:hover]:underline',
    '[&_hr]:my-6 [&_hr]:border-border',
    '[&_del]:line-through [&_s]:line-through [&_strong]:font-semibold',
    '[&_img]:h-auto [&_img]:max-w-full [&_img]:rounded-md [&_picture]:block',
    '[&_table]:w-full [&_table]:border-collapse [&_table]:text-sm',
    '[&_th]:border [&_th]:border-border [&_th]:px-3 [&_th]:py-2 [&_th]:text-left [&_th]:font-semibold',
    '[&_td]:border [&_td]:border-border [&_td]:px-3 [&_td]:py-2',
    '[&_.hljs-comment]:text-muted-foreground [&_.hljs-comment]:italic',
    '[&_.hljs-keyword]:text-primary',
    '[&_.hljs-string]:text-status-success',
    '[&_.hljs-number]:text-status-info',
    '[&_.hljs-literal]:text-status-info',
    '[&_.hljs-built_in]:text-status-info',
    '[&_.hljs-type]:text-brand-text',
    '[&_.hljs-title]:text-brand-text',
    '[&_.hljs-attr]:text-status-warning',
    '[&_.hljs-variable]:text-foreground',
);
