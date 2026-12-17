import { Button } from './button';
import { Heading } from './heading';
import { Link } from './link';
import { Text } from './text';

export type PriceListItem = {
    id: string;
    name: string;
    /** Makes the name a link, e.g. to the service. */
    href?: string;
    action?: { url: string; label: string };
    /** Formatted amount, e.g. "from PLN 280". */
    price: string;
    /** Duration or unit, e.g. "45 min". */
    period?: string;
    description?: string;
    /** What the price covers, shown after the description. */
    notes?: string[];
};

export type PriceListProps = {
    items: PriceListItem[];
    /** Level of the item names in the page outline. */
    headingLevel?: 2 | 3;
    className?: never;
    style?: never;
};

/**
 * Price list read by scanning: name, duration and price share fixed columns
 * on large screens. On phones the price stays on the line of the name.
 */
export function PriceList({ items, headingLevel = 3 }: PriceListProps) {
    return (
        <ul data-slot="price-list" className="flex flex-col">
            {items.map((item) => (
                <li
                    key={item.id}
                    className="grid grid-cols-[minmax(0,1fr)_auto] items-baseline gap-x-6 gap-y-2 border-t border-border py-6 last:border-b lg:grid-cols-[minmax(0,4fr)_minmax(0,4fr)_9rem_11rem] lg:gap-x-8 lg:py-7"
                >
                    <Heading level={headingLevel} variant="subsection">
                        {item.href ? (
                            <Link href={item.href}>{item.name}</Link>
                        ) : (
                            item.name
                        )}
                    </Heading>
                    <p
                        data-slot="price-list-price"
                        className="text-right font-heading text-xl font-semibold whitespace-nowrap text-foreground tabular-nums sm:text-2xl lg:col-start-4 lg:row-start-1"
                    >
                        {item.price}
                    </p>
                    {item.period && (
                        <p className="col-span-2 text-sm text-muted-foreground tabular-nums lg:col-span-1 lg:col-start-3 lg:row-start-1 lg:text-base">
                            {item.period}
                        </p>
                    )}
                    {(item.description || item.notes?.length) && (
                        <div className="col-span-2 flex max-w-prose flex-col gap-1 lg:col-span-1 lg:col-start-2 lg:row-start-1">
                            {item.description && (
                                <Text tone="muted">{item.description}</Text>
                            )}
                            {item.notes?.map((note) => (
                                <Text key={note}>{note}</Text>
                            ))}
                        </div>
                    )}
                    {item.action && (
                        <div className="col-span-2 text-sm lg:col-start-3 lg:text-right">
                            <Button
                                variant="outline"
                                size="sm"
                                href={item.action.url}
                                ariaLabel={`${item.action.label} — ${item.name}`}
                            >
                                {item.action.label}
                            </Button>
                        </div>
                    )}
                </li>
            ))}
        </ul>
    );
}
