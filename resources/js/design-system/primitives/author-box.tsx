import { NavItemLink } from './nav-item-link';

export type AuthorBoxProps = {
    /** Overline of the box, e.g. "About the author". */
    label: string;
    name: string;
    description?: string;
    links?: { id: string; label: string; url: string }[];
    className?: never;
    style?: never;
};

/** Who wrote the article, with links to their profiles. */
export function AuthorBox({
    label,
    name,
    description,
    links = [],
}: AuthorBoxProps) {
    return (
        <aside
            aria-label={label}
            className="flex flex-col gap-2 rounded-xl border border-border-subtle bg-surface-subtle p-6"
        >
            <p className="text-xs font-semibold tracking-widest text-brand-text uppercase">
                {label}
            </p>
            <p className="font-heading text-xl font-semibold">{name}</p>
            {description && (
                <p className="text-sm text-muted-foreground">{description}</p>
            )}
            {links.length > 0 && (
                <ul className="flex flex-wrap gap-4">
                    {links.map((link) => (
                        <li key={link.id}>
                            <NavItemLink
                                item={{
                                    id: link.id,
                                    label: link.label,
                                    href: link.url,
                                    kind: 'external',
                                    newTab: true,
                                }}
                                classes="inline-flex min-h-11 items-center rounded-sm text-sm font-medium underline underline-offset-4 hover:text-primary focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            />
                        </li>
                    ))}
                </ul>
            )}
        </aside>
    );
}
