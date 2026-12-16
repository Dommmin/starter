import { useTranslation } from '@/i18n';
import { cn } from '@/lib/utils';
import { AccessibilitySwitcher } from './accessibility-switcher';
import { BrandLogo, type BrandLogoImage } from './brand-logo';
import { LocaleSwitcher } from './locale-switcher';
import { useSiteBrand } from './site-brand';

export type HeaderUtilityProps = {
    /** Right-hand actions (account controls, mobile menu trigger). */
    children?: React.ReactNode;
    /**
     * Main navigation, placed next to the logo in its own `nav` landmark;
     * the locale switcher stays with the actions on the right.
     */
    navigation?: React.ReactNode;
    /** Image logo; defaults to the logo of the shared `site` settings. */
    logo?: BrandLogoImage;
    /** One-tone text logo name; defaults to the saved site name. */
    brandName?: string;
    /**
     * Hide the accessibility and locale switchers below `sm`; the caller
     * then renders them in its mobile menu (see `MobileNav` `utilities`), so
     * a typical site name fits next to the remaining controls at 360 px.
     */
    switchersInMobileMenu?: boolean;
    /**
     * The accessibility button in the bar: `always`, or only `below-xl` on
     * pages whose floating button takes over from there (`PublicChrome`).
     */
    accessibility?: 'always' | 'below-xl';
    /**
     * Transparent bar laid over the top of the page's opening photo (a hero
     * with `layout="overlay"`): light text, no border, and the content is
     * pulled up under it.
     */
    overlay?: boolean;
    className?: never;
    style?: never;
};

export function HeaderUtility({
    children,
    navigation,
    logo,
    brandName,
    switchersInMobileMenu = false,
    accessibility = 'always',
    overlay = false,
}: HeaderUtilityProps) {
    const { t } = useTranslation();
    const siteBrand = useSiteBrand();

    return (
        <header
            // Theme decoration hook; the overlay bar stays bare over its photo.
            data-slot={overlay ? undefined : 'site-header'}
            className={cn(
                'relative border-b',
                overlay
                    ? // Tokens re-declared for the bar only: light text over the photo.
                      'z-20 -mb-[65px] border-transparent bg-transparent [--foreground:var(--surface-emphasis-foreground)] [--muted-foreground:var(--surface-emphasis-foreground)] [--surface-subtle:oklch(1_0_0/0.14)] [--text-subtle:var(--surface-emphasis-foreground)] sm:-mb-[81px]'
                    : 'z-10 border-border-subtle bg-background/90 backdrop-blur-md',
            )}
        >
            <a
                href="#main-content"
                className="sr-only focus:not-sr-only focus:fixed focus:top-4 focus:left-4 focus:z-50 focus:rounded-md focus:bg-primary focus:px-4 focus:py-2 focus:text-primary-foreground focus:shadow-md focus:ring-2 focus:ring-ring focus:outline-none"
            >
                {t('a11y.skipToContent')}
            </a>
            <div className="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-4 sm:h-20 sm:px-6 lg:px-8">
                <div className="flex min-w-0 items-center gap-8">
                    <BrandLogo
                        image={logo ?? siteBrand.logo}
                        name={brandName ?? siteBrand.brandName}
                    />

                    {navigation && (
                        <nav
                            aria-label={t('a11y.mainNavigation')}
                            className="hidden lg:block"
                        >
                            {navigation}
                        </nav>
                    )}
                </div>

                <div className="flex shrink-0 items-center gap-1.5 sm:gap-3">
                    <div
                        className={cn(
                            'items-center',
                            switchersInMobileMenu ? 'hidden sm:flex' : 'flex',
                        )}
                    >
                        <div
                            className={cn(
                                'flex',
                                accessibility === 'below-xl' && 'xl:hidden',
                            )}
                        >
                            <AccessibilitySwitcher />
                        </div>
                        <LocaleSwitcher />
                    </div>
                    {children}
                </div>
            </div>
        </header>
    );
}
