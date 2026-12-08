import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';
import { Container, type ContainerProps } from './container';

type SectionSpacing = 'compact' | 'default' | 'relaxed';
type SectionTone = 'default' | 'subtle' | 'raised' | 'inverted';

export type SectionProps = {
    children: ReactNode;
    spacing?: SectionSpacing;
    tone?: SectionTone;
    container?: ContainerProps['width'] | 'none';
    id?: string;
    ariaLabelledBy?: string;
    className?: never;
    style?: never;
};

const spacingMap: Record<SectionSpacing, string> = {
    // `--section-scale` is the visual direction's rhythm (1 = neutral).
    compact:
        'py-[calc(1.5rem*var(--section-scale,1))] sm:py-[calc(2.5rem*var(--section-scale,1))]',
    default:
        'py-[calc(3rem*var(--section-scale,1))] sm:py-[calc(4rem*var(--section-scale,1))]',
    relaxed:
        'py-[calc(4rem*var(--section-scale,1))] sm:py-[calc(6rem*var(--section-scale,1))]',
};

const toneMap: Record<SectionTone, string> = {
    default: 'bg-background text-foreground',
    subtle: 'bg-surface-subtle text-foreground',
    raised: 'bg-surface-raised text-foreground',
    inverted: 'bg-surface-emphasis text-surface-emphasis-foreground',
};

export function Section({
    children,
    spacing = 'default',
    tone = 'default',
    container = 'wide',
    id,
    ariaLabelledBy,
}: SectionProps) {
    const content =
        container === 'none' ? (
            children
        ) : (
            <Container width={container}>{children}</Container>
        );

    return (
        <section
            id={id}
            data-slot="section"
            aria-labelledby={ariaLabelledBy}
            data-tone={tone === 'inverted' ? 'inverted' : undefined}
            className={cn(
                'relative w-full',
                spacingMap[spacing],
                toneMap[tone],
            )}
        >
            {content}
        </section>
    );
}
