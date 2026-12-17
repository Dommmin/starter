import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export type DescriptionListItem = {
    id: string;
    label: string;
    value: ReactNode;
};

export type DescriptionListProps = {
    items: DescriptionListItem[];
    /** Translated placeholder shown when an item's value is null/undefined/empty. */
    emptyValuePlaceholder?: string;
    /** Short labels and values (e.g. opening hours) share a line at any width. */
    inline?: boolean;
    className?: never;
    style?: never;
};

export function DescriptionList({
    items,
    emptyValuePlaceholder = '—',
    inline = false,
}: DescriptionListProps) {
    /**
     * Label and value sit side by side only when the list itself is at least
     * 28rem wide (container query), not when the viewport is: a list in a
     * narrow card or split column keeps the stacked layout instead of
     * squeezing the value to a few characters per line.
     */
    return (
        <dl className="@container flex w-full flex-col">
            {items.map((item) => {
                const isEmpty =
                    item.value === null ||
                    item.value === undefined ||
                    item.value === '';

                return (
                    <div
                        key={item.id}
                        className={cn(
                            'grid gap-x-6 gap-y-1 border-b border-border-subtle py-3 last:border-b-0',
                            inline
                                ? 'grid-cols-[5.5rem_minmax(0,1fr)]'
                                : 'grid-cols-1 @md:grid-cols-[minmax(0,200px)_1fr]',
                        )}
                    >
                        <dt className="text-sm font-medium text-muted-foreground">
                            {item.label}
                        </dt>
                        <dd className="min-w-0 text-sm wrap-anywhere text-foreground">
                            {isEmpty ? (
                                <span className="text-muted-foreground">
                                    {emptyValuePlaceholder}
                                </span>
                            ) : (
                                item.value
                            )}
                        </dd>
                    </div>
                );
            })}
        </dl>
    );
}
