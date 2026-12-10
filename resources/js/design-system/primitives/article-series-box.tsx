import { Link as InertiaLink } from '@inertiajs/react';
import { useId } from 'react';
import { usePrefetch } from './prefetch';

export type ArticleSeriesBoxPart = {
    part: number;
    /** Translated "Part 2". */
    partLabel: string;
    title: string;
    url: string;
    isCurrent: boolean;
};

export type ArticleSeriesBoxProps = {
    /** Series name, used as the heading of the box. */
    title: string;
    parts: ArticleSeriesBoxPart[];
    className?: never;
    style?: never;
};

const linkStyles =
    'rounded-sm underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none';

/**
 * Parts of an article series; the one being read is marked and not a link.
 */
export function ArticleSeriesBox({ title, parts }: ArticleSeriesBoxProps) {
    const prefetch = usePrefetch();
    const headingId = useId();

    return (
        <nav
            aria-labelledby={headingId}
            className="rounded-lg border border-border-subtle p-4"
        >
            <h2 id={headingId} className="text-base font-semibold">
                {title}
            </h2>
            <ol className="mt-2 flex flex-col gap-2 text-sm">
                {parts.map((item) => (
                    <li key={item.url} className="flex gap-3">
                        <span className="shrink-0 text-muted-foreground">
                            {item.partLabel}
                        </span>
                        {item.isCurrent ? (
                            <span aria-current="page" className="font-semibold">
                                {item.title}
                            </span>
                        ) : (
                            <InertiaLink
                                prefetch={prefetch}
                                href={item.url}
                                className={linkStyles}
                            >
                                {item.title}
                            </InertiaLink>
                        )}
                    </li>
                ))}
            </ol>
        </nav>
    );
}
