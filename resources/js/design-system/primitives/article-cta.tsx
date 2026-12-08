import { Link as InertiaLink } from '@inertiajs/react';
import { useId } from 'react';

export type ArticleCtaProps = {
    title: string;
    text: string;
    buttonLabel: string;
    /** Relative path or http(s) URL, validated on the server. */
    url: string;
    className?: never;
    style?: never;
};

const buttonStyles =
    'inline-flex min-h-10 items-center self-start rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground transition-opacity duration-150 hover:opacity-90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none';

/** Call to action box under an article. */
export function ArticleCta({ title, text, buttonLabel, url }: ArticleCtaProps) {
    const headingId = useId();

    return (
        <aside
            aria-labelledby={headingId}
            className="flex flex-col gap-3 rounded-lg border border-border-subtle bg-secondary p-6"
        >
            <h2 id={headingId} className="text-xl font-semibold">
                {title}
            </h2>
            <p>{text}</p>
            {url.startsWith('/') ? (
                <InertiaLink href={url} className={buttonStyles}>
                    {buttonLabel}
                </InertiaLink>
            ) : (
                <a href={url} className={buttonStyles} rel="noopener">
                    {buttonLabel}
                </a>
            )}
        </aside>
    );
}
