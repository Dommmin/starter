import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';
import { bindShortWordsIn } from './short-words';

type HeadingLevel = 1 | 2 | 3 | 4 | 5 | 6;
type HeadingVariant = 'display' | 'page' | 'section' | 'subsection' | 'group';
type HeadingTone = 'default' | 'muted' | 'primary' | 'inverted';
type HeadingAlign = 'start' | 'center' | 'end';

export type HeadingProps = {
    children: ReactNode;
    level?: HeadingLevel;
    variant?: HeadingVariant;
    tone?: HeadingTone;
    align?: HeadingAlign;
    id?: string;
    className?: never;
    style?: never;
};

const variantMap: Record<HeadingVariant, string> = {
    // Weight and tracking read the visual direction's tokens; the fallbacks
    // are the neutral look (bold/semibold, tracking-tight).
    display:
        'font-heading text-4xl sm:text-5xl lg:text-6xl [font-weight:var(--heading-display-weight,700)] [letter-spacing:var(--heading-tracking,-0.025em)] [text-transform:var(--heading-transform,none)]',
    page: 'font-heading text-[length:var(--heading-page-size,1.875rem)] sm:text-[length:var(--heading-page-size-sm,2.25rem)] [line-height:var(--heading-page-leading,1.2)] [font-weight:var(--heading-weight,700)] [letter-spacing:var(--heading-tracking,-0.025em)] [text-transform:var(--heading-transform,none)]',
    section:
        'font-heading text-2xl sm:text-3xl [font-weight:var(--heading-weight,600)] [letter-spacing:var(--heading-tracking,-0.025em)] [text-transform:var(--heading-transform,none)]',
    subsection: 'font-sans text-xl sm:text-2xl font-semibold tracking-tight',
    group: 'font-sans text-lg font-semibold tracking-tight',
};

const toneMap: Record<HeadingTone, string> = {
    default: 'text-foreground',
    muted: 'text-muted-foreground',
    primary: 'text-primary',
    inverted: 'text-surface-emphasis-foreground',
};

const alignMap: Record<HeadingAlign, string> = {
    start: 'text-left',
    center: 'text-center',
    end: 'text-right',
};

export function Heading({
    children,
    level = 2,
    variant = 'section',
    tone = 'default',
    align = 'start',
    id,
}: HeadingProps) {
    const Tag = `h${level}` as const;

    return (
        <Tag
            id={id}
            className={cn(
                // A word wider than its column breaks instead of covering the next one.
                'text-balance wrap-break-word',
                variantMap[variant],
                toneMap[tone],
                alignMap[align],
            )}
        >
            {bindShortWordsIn(children)}
        </Tag>
    );
}
