import type { ReactNode } from 'react';
import type { Composition } from '@/design-system/compositions';
import { useTranslation } from '@/i18n';
import { cn } from '@/lib/utils';
import { BrandLogo, type BrandLogoImage } from './brand-logo';
import { Container } from './container';
import { MapEmbed } from './map-embed';
import type { NavItem } from './nav-item';
import { isNavLink, NavItemLink } from './nav-item-link';
import type { OpeningHoursRow } from './opening-hours';
import { Text } from './text';

export type FooterContact = {
    email?: string;
    phone?: string;
    /** Postal address; line breaks (`\n`) are preserved. */
    address?: string;
    /** Tax identification number, shown with a translated label. */
    taxId?: string;
    /** https link to the location on a map; opens in a new tab. */
    mapUrl?: string;
    /** Coordinates (both or none) that enable the click-to-load map. */
    mapLatitude?: number;
    mapLongitude?: number;
    /** Grouped opening hours, see `groupOpeningHours`. */
    openingHours?: OpeningHoursRow[];
};

/** A text link to a social profile (no brand icons); always opens externally. */
export type FooterSocialLink = {
    /** Stable network identifier, e.g. `linkedin`; used as the list key. */
    network: string;
    /** Visible, translated label, e.g. "LinkedIn". */
    label: string;
    url: string;
};

export type FooterProps = {
    layout?: Composition['footer'];
    /**
     * Link columns: a `group` (or any entry with `children`) titles its own
     * column and lists its children; top-level plain links are gathered in
     * one "quick links" column placed first, so no column repeats a link's
     * label as its heading.
     */
    groups?: NavItem[];
    contact?: FooterContact;
    social?: FooterSocialLink[];
    /** Optional logo image passed to `BrandLogo`; the text logo otherwise. */
    logo?: BrandLogoImage;
    /** One-tone text logo name; the catalog brand otherwise. */
    brandName?: string;
    /** One-sentence brand promise under the logo, e.g. the site tagline. */
    description?: string;
    /** Translated copyright line, e.g. "© 2026 Acme. All rights reserved." */
    copyright: string;
    /** Rendered after the copyright line, e.g. a LocaleSwitcher. */
    trailing?: ReactNode;
    /** Reopens the cookie choice; shown next to the copyright line. */
    cookieSettings?: { label: string; onOpen: () => void };
    className?: never;
    style?: never;
};

const linkClasses =
    'text-muted-foreground hover:text-foreground focus-visible:ring-ring rounded-sm text-sm focus-visible:ring-2 focus-visible:outline-none';

function FooterColumn({
    title,
    children,
    inline = false,
}: {
    title: string;
    children: ReactNode;
    inline?: boolean;
}) {
    return (
        <div className="flex min-w-0 flex-col gap-3 wrap-anywhere">
            <h2
                className={
                    inline
                        ? 'sr-only'
                        : 'text-xs font-medium text-foreground sm:text-sm'
                }
            >
                {title}
            </h2>
            <ul
                className={
                    inline
                        ? 'flex flex-wrap gap-x-6 gap-y-3'
                        : 'flex flex-col gap-2'
                }
            >
                {children}
            </ul>
        </div>
    );
}

function telHref(phone: string): string {
    return `tel:${phone.replace(/[^\d+]/g, '')}`;
}

export function Footer({
    layout = 'columns',
    groups = [],
    contact,
    social = [],
    logo,
    brandName,
    description,
    copyright,
    trailing,
    cookieSettings,
}: FooterProps) {
    const { t } = useTranslation();
    const compact = layout === 'compact';
    const separateHours =
        layout === 'contact' && Boolean(contact?.openingHours?.length);
    const hours = contact?.openingHours?.length ? (
        <div data-slot="footer-hours" className="flex min-w-0 flex-col gap-2">
            <h2 className="text-xs font-medium text-foreground sm:text-sm">
                {t('footer.openingHours')}
            </h2>
            <dl className="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-1 text-sm wrap-anywhere text-muted-foreground tabular-nums">
                {contact.openingHours.map((row) => (
                    <div key={row.days} className="contents">
                        <dt>{row.days}</dt>
                        <dd>{row.hours}</dd>
                    </div>
                ))}
            </dl>
        </div>
    ) : null;
    const legalLinks = groups
        .flatMap((group) => [group, ...(group.children ?? [])])
        .filter(isNavLink)
        .filter((link) => link.legal);
    const menu: NavItem[] = groups
        .filter((group) => !group.legal)
        .map((group) => ({
            ...group,
            children: group.children?.filter((link) => !link.legal),
        }));
    const groupColumns = menu.filter((group) =>
        group.children?.some(isNavLink),
    );
    const looseLinks = menu
        .filter((group) => (group.children ?? []).length === 0)
        .filter(isNavLink);

    const columnCount =
        Number(looseLinks.length > 0) +
        groupColumns.length +
        Number(social.length > 0);

    return (
        <footer
            data-slot="site-footer"
            data-layout={layout}
            className="border-t border-border-subtle bg-surface-subtle"
        >
            <Container width="wide" padding="page">
                <div
                    className={cn(
                        'flex flex-col',
                        compact ? 'gap-6 py-8' : 'gap-10 py-12 sm:py-16',
                    )}
                >
                    <div
                        data-slot="footer-content"
                        className={cn(
                            'grid grid-cols-1 lg:grid-cols-12',
                            compact
                                ? 'gap-5 lg:items-center'
                                : 'gap-10 lg:gap-12',
                        )}
                    >
                        <div
                            data-slot="footer-contact"
                            className={cn(
                                'flex min-w-0 flex-col items-start',
                                compact ? 'gap-2' : 'gap-5',
                                separateHours
                                    ? 'lg:col-span-4'
                                    : 'lg:col-span-5',
                            )}
                        >
                            <BrandLogo image={logo} name={brandName} />
                            {description && (
                                <Text tone="muted">{description}</Text>
                            )}
                            {contact?.email && (
                                <a
                                    href={`mailto:${contact.email}`}
                                    className="rounded-sm font-heading text-xl font-semibold tracking-tight wrap-anywhere text-foreground underline decoration-primary/40 underline-offset-8 transition-colors duration-150 hover:text-primary hover:decoration-current focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:text-2xl"
                                >
                                    {contact.email}
                                </a>
                            )}
                            {(contact?.phone ||
                                contact?.address ||
                                contact?.taxId ||
                                contact?.mapUrl ||
                                contact?.mapLatitude !== undefined) && (
                                <div className="flex flex-col gap-2">
                                    {contact.phone && (
                                        <a
                                            href={telHref(contact.phone)}
                                            className={linkClasses}
                                        >
                                            {contact.phone}
                                        </a>
                                    )}
                                    {contact.address && (
                                        <address className="text-sm whitespace-pre-line text-muted-foreground not-italic">
                                            {contact.address}
                                        </address>
                                    )}
                                    {contact.mapLatitude !== undefined &&
                                        contact.mapLongitude !== undefined && (
                                            <MapEmbed
                                                latitude={contact.mapLatitude}
                                                longitude={contact.mapLongitude}
                                                label={t('footer.map')}
                                            />
                                        )}
                                    {contact.mapUrl && (
                                        <NavItemLink
                                            item={{
                                                id: 'map',
                                                label: t('footer.map'),
                                                href: contact.mapUrl,
                                                kind: 'external',
                                                newTab: true,
                                            }}
                                            classes={linkClasses}
                                        />
                                    )}
                                    {contact.taxId && (
                                        <Text variant="caption" tone="muted">
                                            {t('footer.taxId', {
                                                taxId: contact.taxId,
                                            })}
                                        </Text>
                                    )}
                                </div>
                            )}
                            {!separateHours && hours}
                        </div>
                        {separateHours && (
                            <div className="lg:col-span-4">{hours}</div>
                        )}
                        {columnCount > 0 && (
                            <div
                                data-slot="footer-links"
                                className={cn(
                                    'grid min-w-0 gap-8',
                                    separateHours
                                        ? 'lg:col-span-4'
                                        : 'lg:col-span-7',
                                    columnCount === 1
                                        ? 'grid-cols-1'
                                        : 'grid-cols-2',
                                    columnCount >= 3 &&
                                        !separateHours &&
                                        'sm:grid-cols-3',
                                )}
                            >
                                {looseLinks.length > 0 && (
                                    <FooterColumn
                                        title={t('footer.links')}
                                        inline={compact}
                                    >
                                        {looseLinks.map((link) => (
                                            <li key={link.id}>
                                                <NavItemLink
                                                    item={link}
                                                    classes={linkClasses}
                                                />
                                            </li>
                                        ))}
                                    </FooterColumn>
                                )}
                                {groupColumns.map((group) => (
                                    <FooterColumn
                                        key={group.id}
                                        title={group.label}
                                    >
                                        {(group.children ?? [])
                                            .filter(isNavLink)
                                            .map((link) => (
                                                <li key={link.id}>
                                                    <NavItemLink
                                                        item={link}
                                                        classes={linkClasses}
                                                    />
                                                </li>
                                            ))}
                                    </FooterColumn>
                                ))}
                                {social.length > 0 && (
                                    <FooterColumn title={t('footer.social')}>
                                        {social.map((link) => (
                                            <li key={link.network}>
                                                <NavItemLink
                                                    item={{
                                                        id: link.network,
                                                        label: link.label,
                                                        href: link.url,
                                                        kind: 'external',
                                                        newTab: true,
                                                    }}
                                                    classes={linkClasses}
                                                />
                                            </li>
                                        ))}
                                    </FooterColumn>
                                )}
                            </div>
                        )}
                    </div>
                    {layout !== 'contact' && (
                        <p
                            aria-hidden="true"
                            data-slot="footer-wordmark"
                            className="hidden font-heading leading-none tracking-tight text-foreground select-none"
                        >
                            {brandName ?? t('brand.name')}
                        </p>
                    )}
                    <div className="flex flex-col items-start justify-between gap-2 border-t border-border-subtle pt-4 lg:flex-row lg:items-center">
                        <div className="flex flex-col items-start gap-2 sm:flex-row sm:items-center sm:gap-6">
                            <Text variant="caption" tone="muted">
                                {copyright}
                            </Text>
                            {cookieSettings && (
                                <button
                                    type="button"
                                    onClick={cookieSettings.onOpen}
                                    className={cn(
                                        linkClasses,
                                        'min-h-11 text-xs sm:min-h-0',
                                    )}
                                >
                                    {cookieSettings.label}
                                </button>
                            )}
                        </div>
                        <div className="flex flex-wrap items-center gap-x-5 gap-y-1 sm:justify-end">
                            {trailing}
                            {legalLinks.map((link) => (
                                <NavItemLink
                                    key={link.id}
                                    item={link}
                                    classes={cn(
                                        linkClasses,
                                        'inline-flex min-h-11 items-center text-xs wrap-anywhere',
                                    )}
                                />
                            ))}
                        </div>
                    </div>
                </div>
            </Container>
        </footer>
    );
}
