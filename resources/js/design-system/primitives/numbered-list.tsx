import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';
import { Heading } from './heading';
import { Link } from './link';
import { Text } from './text';

export type NumberedListItem = {
    id: string;
    title?: string;
    /** Makes the title a link (e.g. a list of services). */
    href?: string;
    description?: string;
    /** Decoration at the end of the row, e.g. an <Icon>. */
    trailing?: ReactNode;
};

type NumberedListSize = 'default' | 'compact' | 'feature';

export type NumberedListProps = {
    items: NumberedListItem[];
    /** Level of the item titles in the page outline. */
    headingLevel?: 2 | 3 | 4;
    /**
     * `default`: titled rows split by rules (services, process);
     * `compact`: short steps without rules;
     * `feature`: the list is the page's content (services, projects): large
     * heading-font titles and generous rows.
     */
    size?: NumberedListSize;
    className?: never;
    style?: never;
};

/**
 * Ordered list with a two-digit counter (01, 02…) in its own column, set on
 * the baseline of the item's first line, so titles and descriptions share
 * one left edge. The counter is decorative: the `<ol>` already announces
 * the position.
 */
export function NumberedList({
    items,
    headingLevel = 3,
    size = 'default',
}: NumberedListProps) {
    const compact = size === 'compact';
    const feature = size === 'feature';

    return (
        <ol className={cn('flex flex-col', compact ? 'gap-4' : 'gap-0')}>
            {items.map((item, index) => (
                <li
                    key={item.id}
                    className={cn(
                        'grid items-baseline gap-x-3 sm:gap-x-4',
                        feature
                            ? 'grid-cols-[3.5rem_minmax(0,1fr)_auto] sm:grid-cols-[6rem_minmax(0,1fr)_auto]'
                            : 'grid-cols-[2.25rem_minmax(0,1fr)_auto]',
                        !compact &&
                            'border-border-subtle border-t first:border-t-0 first:pt-0 last:pb-0',
                        !compact && (feature ? 'py-10 sm:py-14' : 'py-6'),
                    )}
                >
                    <span
                        aria-hidden="true"
                        className={cn(
                            'text-primary tabular-nums',
                            feature
                                ? 'font-heading text-3xl [font-weight:var(--heading-display-weight,300)] sm:text-5xl'
                                : 'text-sm font-medium',
                        )}
                    >
                        {String(index + 1).padStart(2, '0')}
                    </span>
                    <div
                        className={cn(
                            'flex min-w-0 flex-col gap-2',
                            feature &&
                                '[&_a]:decoration-transparent [&_a:focus-visible]:decoration-current [&_a:hover]:decoration-current',
                        )}
                    >
                        {item.title && (
                            <Heading
                                level={headingLevel}
                                variant={
                                    compact
                                        ? 'group'
                                        : feature
                                          ? 'section'
                                          : 'subsection'
                                }
                            >
                                {item.href ? (
                                    <Link href={item.href}>{item.title}</Link>
                                ) : (
                                    item.title
                                )}
                            </Heading>
                        )}
                        {item.description && (
                            <Text tone={item.title ? 'muted' : 'default'}>
                                {item.description}
                            </Text>
                        )}
                    </div>
                    {item.trailing ? (
                        <span className="self-start">{item.trailing}</span>
                    ) : (
                        <span />
                    )}
                </li>
            ))}
        </ol>
    );
}
