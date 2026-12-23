import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useComposition } from '@/hooks/use-composition';
import { useTranslation } from '@/i18n';
import { AccessibilitySwitcher } from './accessibility-switcher';
import { AnnouncementBar } from './announcement-bar';
import { AnnouncementPopup } from './announcement-popup';
import type { BrandLogoImage } from './brand-logo';
import { CookieConsent, useCookieConsent } from './cookie-consent';
import { Footer, type FooterContact, type FooterSocialLink } from './footer';
import { groupOpeningHours } from './opening-hours';
import type { NavItem } from './nav-item';
import { NewsletterSignup } from './newsletter-signup';
import { PublicHeader } from './public-header';
import { useSiteBrand } from './site-brand';
import { ThemeDecor, ThemePreviewNotice } from './theme-decor';
import { ThemeSwitcher } from './theme-switcher';
import { PrefetchByDefault } from './prefetch';
import { useSpaLinks } from './use-spa-links';

export type PublicChromeFooter = {
    /**
     * Defaults to "© {year} {footer text or name}" from the shared `site`
     * settings, then "© {year} {brand.name}" (common catalog).
     */
    copyright?: string;
    /** Defaults to the shared `navigation.footer` menu of public pages. */
    groups?: NavItem[];
    /** Defaults to the contact details of the shared `site` settings. */
    contact?: FooterContact;
    /** Defaults to the social links of the shared `site` settings. */
    social?: FooterSocialLink[];
};

export type PublicChromeProps = {
    /** Defaults to the shared `navigation.header` menu of public pages. */
    navItems?: NavItem[];
    footer?: PublicChromeFooter;
    /**
     * Optional image logo shown in the header and footer. Defaults to the
     * logo of the shared `site` settings.
     */
    logo?: BrandLogoImage;
    /**
     * The page opens with a full-bleed photo (a `Hero` with `layout="overlay"`):
     * the header becomes transparent over it.
     */
    headerOverlay?: boolean;
    /**
     * Shows the newsletter sign-up above the footer (when the server enables
     * it). Off on a page whose own form already signs up for the newsletter.
     */
    newsletterSignup?: boolean;
    /** Page content, rendered inside `<main id="main-content">`. */
    children: ReactNode;
    className?: never;
    style?: never;
};

function withoutNull<Value>(
    value: Value | null | undefined,
): Value | undefined {
    return value ?? undefined;
}

/**
 * Frame of every public page: header (brand, menu, locale switcher, auth
 * controls with the theme choice for signed-in users), the `main` landmark
 * targeted by the skip link, and the footer with the theme switcher for
 * guests. Menus come from the shared `navigation` prop (managed in
 * the admin panel) unless the page passes its own items.
 *
 * Brand, logo, copyright, contact details and social links default to the
 * shared `site` prop (site settings); a page may override each of them. The
 * saved site name replaces the two-tone catalog text logo only once the
 * settings were saved (`site.isCustomized`). The announcement bar of the
 * settings (`site.announcement`, already filtered by locale and time window
 * on the server) is rendered above the header.
 */
export function PublicChrome({
    navItems,
    footer,
    logo,
    headerOverlay = false,
    newsletterSignup = true,
    children,
}: PublicChromeProps) {
    useSpaLinks();
    const { t } = useTranslation();
    const {
        auth,
        navigation,
        consent,
        i18n,
        site: sharedSite,
        theme,
    } = usePage().props;
    const site = sharedSite as App.Data.Settings.SiteSettingsData | undefined;
    const cookieConsent = useCookieConsent(consent);

    const composition = useComposition();
    const siteBrand = useSiteBrand();
    const resolvedLogo = logo ?? siteBrand.logo;
    const brandName = siteBrand.brandName;
    const copyrightHolder = site
        ? (site.footerText ?? site.name)
        : t('brand.name');
    const copyright =
        footer?.copyright ?? `© ${new Date().getFullYear()} ${copyrightHolder}`;
    const contact: FooterContact | undefined =
        footer?.contact ??
        (site
            ? {
                  email: withoutNull(site.contact.email),
                  phone: withoutNull(site.contact.phone),
                  address: withoutNull(site.contact.address),
                  taxId: withoutNull(site.contact.taxId),
                  mapUrl: withoutNull(site.contact.mapUrl),
                  mapLatitude: withoutNull(site.contact.mapLatitude),
                  mapLongitude: withoutNull(site.contact.mapLongitude),
                  openingHours: site.contact.openingHours
                      ? groupOpeningHours(
                            site.contact.openingHours,
                            (day) => t(`weekdaysShort.${day}`),
                            t('footer.closed'),
                        )
                      : undefined,
              }
            : undefined);
    const announcement = site?.announcement;
    const social: FooterSocialLink[] | undefined =
        footer?.social ??
        site?.social.map(({ network, label, url }) => ({
            network,
            label,
            url,
        }));

    return (
        <PrefetchByDefault value>
            <div className="flex min-h-svh flex-col">
                {announcement?.display === 'popup' && (
                    <AnnouncementPopup
                        message={announcement.message}
                        title={t('announcement.label')}
                        closeLabel={t('announcement.close')}
                        paused={
                            cookieConsent.isActive &&
                            cookieConsent.granted === null
                        }
                        link={
                            announcement.linkUrl && announcement.linkLabel
                                ? {
                                      href: announcement.linkUrl,
                                      label: announcement.linkLabel,
                                  }
                                : undefined
                        }
                    />
                )}
                {announcement && announcement.display !== 'popup' && (
                    <AnnouncementBar
                        message={announcement.message}
                        tone={announcement.tone}
                        link={
                            announcement.linkUrl && announcement.linkLabel
                                ? {
                                      href: announcement.linkUrl,
                                      label: announcement.linkLabel,
                                  }
                                : undefined
                        }
                        regionLabel={t('announcement.label')}
                    />
                )}

                <PublicHeader
                    navItems={navItems ?? navigation?.header}
                    logo={resolvedLogo}
                    brandName={brandName}
                    overlay={headerOverlay}
                />
                {!headerOverlay && (
                    <ThemeDecor effect={theme?.effect} place="header" />
                )}

                {consent && (
                    <CookieConsent consent={consent} state={cookieConsent} />
                )}

                <main id="main-content" className="flex-1">
                    {children}
                </main>

                {newsletterSignup && (
                    <NewsletterSignup
                        privacyUrl={consent?.policyUrl}
                        localePrefix={
                            i18n && i18n.locale !== i18n.defaultLocale
                                ? i18n.locale
                                : null
                        }
                    />
                )}

                <Footer
                    layout={
                        composition.footer === 'compact' &&
                        contact?.openingHours?.length
                            ? 'contact'
                            : composition.footer
                    }
                    copyright={copyright}
                    groups={footer?.groups ?? navigation?.footer}
                    contact={contact}
                    social={social}
                    logo={resolvedLogo}
                    brandName={brandName}
                    description={withoutNull(site?.tagline)}
                    trailing={
                        auth?.user ? undefined : (
                            <ThemeSwitcher variant="inline" />
                        )
                    }
                    cookieSettings={
                        cookieConsent.isActive
                            ? {
                                  label: t('cookies.footerLink'),
                                  onOpen: cookieConsent.openSettings,
                              }
                            : undefined
                    }
                />

                <AccessibilitySwitcher variant="floating" />
                <ThemeDecor effect={theme?.effect} place="page" />
                {theme?.preview && (
                    <ThemePreviewNotice editUrl={theme.editUrl} />
                )}
            </div>
        </PrefetchByDefault>
    );
}
