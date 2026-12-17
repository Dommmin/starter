import { useEffect, useState } from 'react';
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
    /**
     * Keep the bar on top while the page scrolls; after a short scroll it
     * narrows and gets a shadow. An overlay bar turns solid at that point.
     * The bar keeps its full height in the page flow, so the content does
     * not jump when it narrows.
     */
    sticky?: boolean;
    className?: never;
    style?: never;
};

const SCROLL_THRESHOLD = 24;

/** True once the page is scrolled past the threshold; always false off. */
function useScrolled(enabled: boolean): boolean {
    const [scrolled, setScrolled] = useState(false);

    useEffect(() => {
        if (!enabled) {
            setScrolled(false);

            return;
        }

        const update = () => setScrolled(window.scrollY > SCROLL_THRESHOLD);

        update();
        window.addEventListener('scroll', update, { passive: true });

        return () => window.removeEventListener('scroll', update);
    }, [enabled]);

    return scrolled;
}

export function HeaderUtility({
    children,
    navigation,
    logo,
    brandName,
    switchersInMobileMenu = false,
    accessibility = 'always',
    overlay = false,
    sticky = false,
}: HeaderUtilityProps) {
    const { t } = useTranslation();
    const siteBrand = useSiteBrand();
    const scrolled = useScrolled(sticky);
    const transparent = overlay && !scrolled;

    const barClasses = cn(
        'border-b',
        transparent
            ? // Tokens re-declared for the bar only: light text over the photo.
              'border-transparent bg-transparent [--foreground:var(--surface-emphasis-foreground)] [--muted-foreground:var(--surface-emphasis-foreground)] [--surface-subtle:oklch(1_0_0/0.14)] [--text-subtle:var(--surface-emphasis-foreground)]'
            : 'border-border-subtle bg-background/90 backdrop-blur-md',
        sticky && scrolled && 'shadow-sm',
    );

    return (
        <header
            // Theme decoration hook; the overlay bar stays bare over its photo.
            // A sticky frame is neutral: the hook sits on the bar inside it,
            // because themes also set `position` on the decorated element.
            data-slot={overlay || sticky ? undefined : 'site-header'}
            className={cn(
                sticky
                    ? // Full-height, click-through frame; only the bar takes clicks.
                      'pointer-events-none sticky top-0 z-30 h-[65px] sm:h-[81px]'
                    : 'relative',
                !sticky && barClasses,
                !sticky && (overlay ? 'z-20' : 'z-10'),
                overlay && '-mb-[65px] sm:-mb-[81px]',
            )}
        >
            <a
                href="#main-content"
                className="sr-only focus:not-sr-only focus:fixed focus:top-4 focus:left-4 focus:z-50 focus:rounded-md focus:bg-primary focus:px-4 focus:py-2 focus:text-primary-foreground focus:shadow-md focus:ring-2 focus:ring-ring focus:outline-none"
            >
                {t('a11y.skipToContent')}
            </a>
            <div
                data-slot={sticky && !transparent ? 'site-header' : undefined}
                className={cn(
                    sticky && 'pointer-events-auto transition-shadow',
                    sticky && barClasses,
                )}
            >
                <div
                    className={cn(
                        'mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8',
                        sticky
                            ? 'transition-[height] duration-200 motion-reduce:transition-none'
                            : '',
                        sticky && scrolled ? 'h-14' : 'h-16 sm:h-20',
                    )}
                >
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
                                switchersInMobileMenu
                                    ? 'hidden sm:flex'
                                    : 'flex',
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
            </div>
        </header>
    );
}
