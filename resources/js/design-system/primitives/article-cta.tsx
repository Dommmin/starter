import { useId } from 'react';
import { LeadMagnetOffer } from './lead-magnet-offer';

export type ArticleCtaProps = {
    title: string;
    text: string;
    /** Empty when the box offers a material. */
    buttonLabel: string;
    /** Relative path or http(s) URL, validated on the server. Empty when the box offers a material. */
    url: string;
    /** The material whose form the box shows instead of a link. */
    magnet?: App.Data.Content.LeadMagnetOfferData | null;
    className?: never;
    style?: never;
};

const buttonStyles =
    'inline-flex min-h-10 items-center self-start rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground transition-opacity duration-150 hover:opacity-90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none';

/** Call to action box under an article. */
export function ArticleCta({
    title,
    text,
    buttonLabel,
    url,
    magnet,
}: ArticleCtaProps) {
    const headingId = useId();

    return (
        <aside
            aria-labelledby={headingId}
            className="flex flex-col gap-3 rounded-lg border border-border-subtle bg-secondary p-6"
        >
            <h2 id={headingId} className="text-xl font-semibold">
                {title}
            </h2>
            <p className="whitespace-pre-line">{text}</p>
            {magnet ? (
                <LeadMagnetOffer
                    slug={magnet.slug}
                    ctaLabel={magnet.ctaLabel}
                    source="article"
                />
            ) : (
                // A plain link: the address may be a file or another site.
                <a href={url} className={buttonStyles} rel="noopener">
                    {buttonLabel}
                </a>
            )}
        </aside>
    );
}
