import { Link as InertiaLink } from '@inertiajs/react';
import { cn } from '@/lib/utils';
import { usePrefetch } from './prefetch';

export type ArticleNeighbour = {
    /** Translated "Previous article" / "Next article". */
    label: string;
    title: string;
    url: string;
};

export type ArticleNeighboursProps = {
    /** Accessible name of the navigation. */
    label: string;
    previous?: ArticleNeighbour;
    next?: ArticleNeighbour;
    className?: never;
    style?: never;
};

const cardStyles =
    'flex h-full flex-col gap-1 rounded-lg border border-border-subtle p-4 transition-colors duration-150 hover:bg-secondary focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none';

/**
 * Previous and next article. The next one stays on the right when there is
 * no previous one; with neither, nothing renders.
 */
export function ArticleNeighbours({
    label,
    previous,
    next,
}: ArticleNeighboursProps) {
    const prefetch = usePrefetch();
    if (!previous && !next) {
        return null;
    }

    return (
        <nav aria-label={label} className="grid gap-3 sm:grid-cols-2">
            {previous && (
                <InertiaLink
                    prefetch={prefetch}
                    href={previous.url}
                    rel="prev"
                    className={cardStyles}
                >
                    <span className="text-xs text-muted-foreground">
                        {previous.label}
                    </span>
                    <span className="font-medium">{previous.title}</span>
                </InertiaLink>
            )}
            {next && (
                <InertiaLink
                    prefetch={prefetch}
                    href={next.url}
                    rel="next"
                    className={cn(cardStyles, 'sm:col-start-2 sm:text-right')}
                >
                    <span className="text-xs text-muted-foreground">
                        {next.label}
                    </span>
                    <span className="font-medium">{next.title}</span>
                </InertiaLink>
            )}
        </nav>
    );
}
