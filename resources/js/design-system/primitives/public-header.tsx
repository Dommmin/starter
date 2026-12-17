import { usePage } from '@inertiajs/react';
import * as CollapsiblePrimitive from '@radix-ui/react-collapsible';
import { ChevronDown, LogIn, UserPlus } from 'lucide-react';
import { useRef, useState, type ReactNode } from 'react';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';
import { useTranslation } from '@/i18n';
import type { User } from '@/types';
import { login } from '@/routes';
import { login as localizedLogin } from '@/routes/localized';
import { AccessibilitySwitcher } from './accessibility-switcher';
import type { BrandLogoImage } from './brand-logo';
import { Button } from './button';
import { HeaderUtility } from './header-utility';
import {
    lazyPopupTriggerProps,
    useLazyMenuState,
    useLazyModule,
    type LazyPopupTriggerProps,
} from './lazy-popup';
import { LocaleSwitcher } from './locale-switcher';
import { MobileNav } from './mobile-nav';
import { SiteSearch } from './site-search';
import { ThemeSwitcher } from './theme-switcher';
import type { NavItem } from './nav-item';
import { isCurrentNavItem, isNavLink, NavItemLink } from './nav-item-link';

export type PublicHeaderProps = {
    /**
     * Main navigation. Entries with `children` (one level) open a disclosure
     * submenu on desktop and render nested in the mobile panel.
     */
    navItems?: NavItem[];
    /** Optional image logo; the text logo otherwise. */
    logo?: BrandLogoImage;
    /** One-tone text logo name; the catalog brand otherwise. */
    brandName?: string;
    /** Transparent bar over the opening photo; see `HeaderUtility`. */
    overlay?: boolean;
    className?: never;
    style?: never;
};

const topLinkClasses =
    'text-muted-foreground hover:text-foreground hover:bg-surface-subtle aria-[current=page]:text-foreground inline-flex min-h-[44px] items-center rounded-md px-2 text-sm font-medium transition-colors duration-150 focus-visible:ring-ring focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:outline-none';
const parentLinkClasses =
    'text-muted-foreground hover:text-foreground hover:bg-surface-subtle aria-[current=page]:text-foreground inline-flex min-h-[44px] items-center rounded-md pl-2 pr-1 text-sm font-medium transition-colors duration-150 focus-visible:ring-ring focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:outline-none';
const submenuLinkClasses =
    'text-foreground hover:bg-surface-subtle aria-[current=page]:bg-surface-subtle focus-visible:ring-ring block rounded-md px-3 py-2 text-sm whitespace-nowrap focus-visible:ring-2 focus-visible:outline-none';

/**
 * Disclosure submenu, deliberately not an ARIA `menu`: links stay in the Tab
 * order, Escape closes and returns focus to the trigger, and focus leaving
 * the item closes it. An entry with its own `href` renders as a link next to
 * a chevron toggle, so the submenu lists only its children; a `group` is a
 * labelled toggle.
 */
function DesktopSubmenu({ item }: { item: NavItem }) {
    const { t, locale } = useTranslation();
    const { url } = usePage();
    const [open, setOpen] = useState(false);
    const triggerRef = useRef<HTMLButtonElement>(null);
    const parent = isNavLink(item) ? { ...item, children: undefined } : null;
    const links = (item.children ?? []).filter(isNavLink);
    const hasCurrent = links.some((link) =>
        isCurrentNavItem(link, url, locale),
    );
    const submenuLabel = t('nav.submenu', { label: item.label });

    return (
        <CollapsiblePrimitive.Root
            open={open}
            onOpenChange={setOpen}
            className="relative"
            onKeyDown={(event) => {
                if (event.key === 'Escape' && open) {
                    event.stopPropagation();
                    setOpen(false);
                    triggerRef.current?.focus();
                }
            }}
            onBlur={(event) => {
                if (
                    !event.currentTarget.contains(
                        event.relatedTarget as Node | null,
                    )
                ) {
                    setOpen(false);
                }
            }}
        >
            {parent ? (
                <div className="flex items-center">
                    <NavItemLink item={parent} classes={parentLinkClasses} />
                    <CollapsiblePrimitive.Trigger
                        ref={triggerRef}
                        aria-label={submenuLabel}
                        data-current={hasCurrent ? 'true' : undefined}
                        className="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-md text-muted-foreground hover:bg-surface-subtle hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none data-[current=true]:text-foreground [&[data-state=open]>svg]:rotate-180"
                    >
                        <ChevronDown
                            className="size-4 shrink-0 transition-transform"
                            aria-hidden="true"
                        />
                    </CollapsiblePrimitive.Trigger>
                </div>
            ) : (
                <CollapsiblePrimitive.Trigger
                    ref={triggerRef}
                    data-current={hasCurrent ? 'true' : undefined}
                    className="inline-flex min-h-[44px] items-center gap-1 rounded-md px-2 text-sm font-medium text-muted-foreground hover:bg-surface-subtle hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none data-[current=true]:text-foreground [&[data-state=open]>svg]:rotate-180"
                >
                    {item.label}
                    <ChevronDown
                        className="size-4 shrink-0 text-muted-foreground transition-transform"
                        aria-hidden="true"
                    />
                </CollapsiblePrimitive.Trigger>
            )}
            <CollapsiblePrimitive.Content className="absolute top-full left-0 z-20 mt-2 min-w-48 rounded-lg border border-border-subtle bg-background p-2 shadow-lg">
                <ul aria-label={submenuLabel}>
                    {links.map((link) => (
                        <li key={link.id}>
                            <NavItemLink
                                item={link}
                                classes={submenuLinkClasses}
                                onNavigate={() => setOpen(false)}
                            />
                        </li>
                    ))}
                </ul>
            </CollapsiblePrimitive.Content>
        </CollapsiblePrimitive.Root>
    );
}

const loadAccountMenu = () => import('./account-menu');

/**
 * Avatar trigger of the account menu; the menu itself loads on the first
 * opening.
 */
function AccountMenuTrigger({ user }: { user: User }) {
    const { t } = useTranslation();
    const getInitials = useInitials();
    const menu = useLazyMenuState();
    const { module, preload } = useLazyModule(loadAccountMenu, menu.open);

    const renderTrigger = (props?: LazyPopupTriggerProps) => (
        <button
            type="button"
            className="flex min-h-[44px] cursor-pointer items-center rounded-full py-1 pr-1.5 pl-1.5 transition-colors hover:bg-surface-subtle focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none sm:pr-3.5"
            aria-label={t('a11y.userMenu')}
            {...props}
        >
            <Avatar className="h-8 w-8 overflow-hidden rounded-full border border-border-subtle">
                <AvatarImage src={user.avatar} alt={user.name} />
                <AvatarFallback className="rounded-full bg-primary text-xs font-semibold text-primary-foreground">
                    {getInitials(user.name ?? '')}
                </AvatarFallback>
            </Avatar>
            <span className="ml-2 hidden max-w-[120px] truncate text-sm font-medium sm:inline sm:max-w-[160px]">
                {user.name}
            </span>
        </button>
    );

    if (!module) {
        return renderTrigger(
            lazyPopupTriggerProps('menu', {
                open: menu.openFromTrigger,
                preload,
            }),
        );
    }

    const AccountMenu = module.default;

    return (
        <AccountMenu
            trigger={renderTrigger()}
            user={user}
            open={menu.open}
            openedWithKeyboard={menu.openedWithKeyboard}
            onOpenChange={menu.setOpen}
        />
    );
}

export function PublicHeader({
    navItems = [],
    logo,
    brandName,
    overlay = false,
}: PublicHeaderProps) {
    const { t, locale, defaultLocale } = useTranslation();
    const page = usePage();
    const { auth, search } = page.props;

    const loginUrl =
        locale === defaultLocale ? login.url() : localizedLogin.url({ locale });
    const { registerUrl } = auth;

    // Optional: error pages may render without the shared settings.
    const site = page.props.site as
        | App.Data.Settings.SiteSettingsData
        | undefined;
    const showLoginLink = site?.showLoginLink ?? true;
    const hasAuthControls =
        Boolean(auth.user) || showLoginLink || registerUrl !== null;

    // Below `md` a guest's sign-in and sign-up move into the menu panel, so
    // the brand keeps one line next to the locale switcher and menu trigger.
    const guestActionsInMenu =
        !auth.user && hasAuthControls && navItems.length > 0;

    const authControls: ReactNode = auth.user ? (
        <AccountMenuTrigger user={auth.user} />
    ) : (
        <>
            {showLoginLink && (
                <Button
                    variant="ghost"
                    size="default"
                    href={loginUrl}
                    ariaLabel={t('nav.login')}
                    responsiveLabel
                >
                    <LogIn className="h-4 w-4" aria-hidden="true" />
                    <span>{t('nav.login')}</span>
                </Button>
            )}
            {registerUrl !== null && (
                <Button
                    variant="primary"
                    size="default"
                    href={registerUrl}
                    ariaLabel={t('nav.register')}
                    responsiveLabel
                >
                    <UserPlus className="h-4 w-4" aria-hidden="true" />
                    <span>{t('nav.register')}</span>
                </Button>
            )}
        </>
    );

    return (
        <HeaderUtility
            // The floating button of the page frame takes over from `xl` up.
            accessibility="below-xl"
            logo={logo}
            brandName={brandName}
            switchersInMobileMenu
            overlay={overlay}
            sticky={site?.stickyHeader ?? false}
            navigation={
                navItems.length > 0 ? (
                    <ul className="flex items-center gap-1">
                        {navItems.map((item) => (
                            <li key={item.id}>
                                {(item.children ?? []).length > 0 ? (
                                    <DesktopSubmenu item={item} />
                                ) : isNavLink(item) ? (
                                    <NavItemLink
                                        item={item}
                                        classes={topLinkClasses}
                                    />
                                ) : null}
                            </li>
                        ))}
                    </ul>
                ) : undefined
            }
        >
            {hasAuthControls && (
                <div
                    className={
                        guestActionsInMenu
                            ? 'hidden items-center gap-3 md:flex'
                            : 'flex items-center gap-1.5 sm:gap-3'
                    }
                >
                    {authControls}
                </div>
            )}
            {search !== undefined && (
                <SiteSearch
                    searchUrl={search.url}
                    suggestionsUrl={search.suggestionsUrl}
                />
            )}
            {/* Below `sm` the menu also holds the theme, locale and
                accessibility switchers, so it is rendered there even without
                navigation items. */}
            <div className={navItems.length > 0 ? 'lg:hidden' : 'sm:hidden'}>
                <MobileNav
                    title={t('nav.menuTitle')}
                    items={navItems}
                    openLabel={t('a11y.openMenu')}
                    closeLabel={t('a11y.closeMenu')}
                    utilities={
                        <>
                            <ThemeSwitcher variant="labelled" />
                            <LocaleSwitcher variant="labelled" />
                            <AccessibilitySwitcher variant="labelled" />
                        </>
                    }
                    footer={
                        guestActionsInMenu ? (
                            <>
                                {showLoginLink && (
                                    <Button variant="outline" href={loginUrl}>
                                        {t('nav.login')}
                                    </Button>
                                )}
                                {registerUrl !== null && (
                                    <Button
                                        variant="primary"
                                        href={registerUrl}
                                    >
                                        {t('nav.register')}
                                    </Button>
                                )}
                            </>
                        ) : undefined
                    }
                />
            </div>
        </HeaderUtility>
    );
}
