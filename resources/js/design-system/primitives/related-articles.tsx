import { Link as InertiaLink } from '@inertiajs/react';
import { useId } from 'react';
import { usePrefetch } from './prefetch';

export type RelatedArticle = {
    title: string;
    url: string;
    /** Translated publication date. */
    meta?: string;
};

export type RelatedArticlesProps = {
    title: string;
    items: RelatedArticle[];
    className?: never;
    style?: never;
};

/** Links to related articles. An empty list renders nothing. */
export function RelatedArticles({ title, items }: RelatedArticlesProps) {
    const prefetch = usePrefetch();
    const headingId = useId();

    if (items.length === 0) {
        return null;
    }

    return (
        <section aria-labelledby={headingId}>
            <h2 id={headingId} className="text-xl font-semibold">
                {title}
            </h2>
            <ul className="mt-3 grid gap-3 sm:grid-cols-3">
                {items.map((item) => (
                    <li key={item.url}>
                        <InertiaLink
                            prefetch={prefetch}
                            href={item.url}
                            className="flex h-full flex-col gap-1 rounded-lg border border-border-subtle p-4 transition-colors duration-150 hover:bg-secondary focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                        >
                            <span className="font-medium">{item.title}</span>
                            {item.meta && (
                                <span className="text-xs text-muted-foreground">
                                    {item.meta}
                                </span>
                            )}
                        </InertiaLink>
                    </li>
                ))}
            </ul>
        </section>
    );
}
