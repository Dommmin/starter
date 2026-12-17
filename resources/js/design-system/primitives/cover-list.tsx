import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';
import { Heading } from './heading';
import { Link } from './link';
import { Stack } from './stack';
import { Text } from './text';

export type CoverListItem = {
    id: string;
    title: string;
    /** Makes the title a link and the whole entry clickable. */
    href?: string;
    /** The link leaves the site (opens in a new tab). */
    external?: boolean;
    /** Accessible name of the link when the title alone is not enough. */
    ariaLabel?: string;
    /** Category above the title. */
    eyebrow?: string;
    description?: string;
    /** Usually an <Image fit="cover">; the list crops it to its frame. */
    media?: ReactNode;
};

export type CoverListProps = {
    items: CoverListItem[];
    /** Level of the item titles in the page outline. */
    headingLevel?: 2 | 3;
    className?: never;
    style?: never;
};

const frame =
    'bg-surface-subtle block w-full overflow-hidden [&_img]:size-full [&_img]:object-cover [&_picture]:block [&_picture]:size-full [&_img]:transition-transform [&_img]:duration-700 [&_img]:ease-[cubic-bezier(0.22,1,0.36,1)] motion-safe:group-hover/cover:[&_img]:scale-[1.03]';

function Copy({
    item,
    headingLevel,
    index,
}: {
    item: CoverListItem;
    headingLevel: 2 | 3;
    index: number;
}) {
    return (
        <Stack gap="tight">
            <span
                aria-hidden="true"
                className="font-heading text-3xl [font-weight:var(--heading-display-weight,300)] text-primary tabular-nums sm:text-5xl"
            >
                {String(index + 1).padStart(2, '0')}
            </span>
            {item.eyebrow && (
                <Text variant="label" tone="primary" as="p">
                    {item.eyebrow}
                </Text>
            )}
            {/* The title link is underlined only on hover and focus. */}
            <div className="[&_a]:decoration-transparent [&_a:focus-visible]:decoration-current [&_a:hover]:decoration-current">
                <Heading level={headingLevel} variant="section">
                    {item.href ? (
                        <Link
                            href={item.href}
                            external={item.external}
                            ariaLabel={item.ariaLabel}
                        >
                            {item.title}
                        </Link>
                    ) : (
                        item.title
                    )}
                </Heading>
            </div>
            {item.description && <Text tone="muted">{item.description}</Text>}
        </Stack>
    );
}

/**
 * Magazine list of entries with a cover: the first one leads (wide photo
 * beside its text), the rest follow in two columns, the second column set
 * lower so the rows do not line up like a table. An entry left alone in the
 * last row mirrors the lead instead of leaving half of the row empty. Entries without a cover
 * show their text only. One column on small screens.
 */
export function CoverList({ items, headingLevel = 2 }: CoverListProps) {
    const [lead, ...rest] = items;

    if (!lead) {
        return null;
    }

    return (
        <div className="flex flex-col gap-16 sm:gap-24">
            <article className="group/cover grid grid-cols-1 items-start gap-6 lg:grid-cols-[7fr_5fr] lg:items-end lg:gap-12">
                {lead.media && (
                    <div className={cn(frame, 'aspect-[3/2]')}>
                        {lead.media}
                    </div>
                )}
                <Copy item={lead} headingLevel={headingLevel} index={0} />
            </article>
            {rest.length > 0 && (
                <div className="grid grid-cols-1 gap-x-12 gap-y-16 sm:grid-cols-2 sm:gap-y-24">
                    {rest.map((item, index) => {
                        const alone =
                            index === rest.length - 1 && index % 2 === 0;

                        return (
                            <article
                                key={item.id}
                                className={cn(
                                    'group/cover flex flex-col gap-5',
                                    index % 2 === 1 && 'sm:mt-24',
                                    alone &&
                                        'sm:col-span-2 lg:grid lg:grid-cols-[5fr_7fr] lg:items-end lg:gap-12',
                                )}
                            >
                                {item.media && (
                                    <div
                                        className={cn(
                                            frame,
                                            alone
                                                ? 'aspect-[3/2] lg:order-last'
                                                : 'aspect-[4/5]',
                                        )}
                                    >
                                        {item.media}
                                    </div>
                                )}
                                <Copy
                                    item={item}
                                    headingLevel={headingLevel}
                                    index={index + 1}
                                />
                            </article>
                        );
                    })}
                </div>
            )}
        </div>
    );
}
