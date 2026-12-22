import type { InertiaLinkProps } from '@inertiajs/react';
import { Link, router } from '@inertiajs/react';
import * as DialogPrimitive from '@radix-ui/react-dialog';
import type { LucideIcon } from 'lucide-react';
import {
    ChevronDown,
    ChevronRight,
    ExternalLink,
    LogOut,
    Menu,
    Monitor,
    Moon,
    Search,
    Sun,
    User as UserIcon,
    X,
} from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { Appearance } from '@/hooks/use-appearance';
import { useAppearance } from '@/hooks/use-appearance';
import { useInitials } from '@/hooks/use-initials';
import { useTranslation } from '@/i18n';
import { cn } from '@/lib/utils';
import { useAdminLocaleChange } from './admin-locale-select';
import { CommandPalette } from './command-palette';
import type {
    CommandPaletteItem,
    CommandPaletteSearch,
} from './command-palette';
import { useReturnFocus } from './return-focus';
import { NotificationCenter } from './notification-center';
import type { NotificationCenterProps } from './notification-center';

type Href = NonNullable<InertiaLinkProps['href']>;

/** A sub-entry of a nav item. Its `id` is unique only among its siblings. */
export type AdminNavChild = {
    id: string;
    label: string;
    href: Href;
    keywords?: string[];
    isCurrent: boolean;
    /** A part of the screen: indexed by the command palette, never drawn. */
    searchOnly?: boolean;
};

export type AdminNavItem = {
    id: string;
    label: string;
    href: Href;
    icon: LucideIcon;
    /** Extra words the command palette matches. */
    keywords?: string[];
    isCurrent: boolean;
    children?: AdminNavChild[];
};

export type AdminNavGroup = {
    id: string;
    /** Omit for the ungrouped first entry (dashboard). */
    label?: string;
    /** A labelled group starts folded unless this is set or it holds the current page. */
    defaultOpen?: boolean;
    items: AdminNavItem[];
};

export type AdminBreadcrumb = {
    label: string;
    /** Omit for the current page (last crumb). */
    href?: Href;
};

export type AdminShellUser = {
    name: string;
    email: string;
    roleLabel?: string;
};

export type AdminShellProps = {
    brandName: string;
    brandSubtitle: string;
    homeHref: Href;
    /** The public site, opened in a new tab from the topbar. */
    siteHref: string;
    navGroups: AdminNavGroup[];
    footerItems: AdminNavItem[];
    breadcrumbs: AdminBreadcrumb[];
    user: AdminShellUser;
    profileHref: Href;
    logoutHref: Href;
    /** Record search of the command palette (⌘K). */
    commandSearch?: CommandPaletteSearch;
    /** Extra local entries of the command palette, e.g. settings sections. */
    commandItems?: CommandPaletteItem[];
    /** The bell in the topbar. */
    notifications?: NotificationCenterProps;
    children: ReactNode;
    className?: never;
    style?: never;
};

const focusRing =
    'focus-visible:ring-ring focus-visible:ring-2 focus-visible:outline-none';

const themeModes: { value: Appearance; icon: LucideIcon; labelKey: string }[] =
    [
        { value: 'light', icon: Sun, labelKey: 'theme.light' },
        { value: 'dark', icon: Moon, labelKey: 'theme.dark' },
        { value: 'system', icon: Monitor, labelKey: 'theme.system' },
    ];

function Kbd({ children }: { children: string }) {
    return (
        <kbd className="inline-grid h-[18px] min-w-[18px] place-items-center rounded-[4px] border border-b-2 border-border bg-card px-1 font-mono text-[10.5px] text-muted-foreground">
            {children}
        </kbd>
    );
}

function NavLink({
    item,
    onNavigate,
}: {
    item: AdminNavItem;
    onNavigate?: () => void;
}) {
    const ItemIcon = item.icon;

    return (
        <Link
            href={item.href}
            prefetch
            onClick={onNavigate}
            aria-current={item.isCurrent ? 'page' : undefined}
            className={cn(
                'group flex h-9.5 items-center gap-3 rounded-md px-3 font-[450] text-sidebar-foreground hover:bg-sidebar-accent hover:text-sidebar-accent-foreground max-md:h-11 pointer-coarse:h-11',
                'aria-[current=page]:bg-sidebar-accent aria-[current=page]:font-semibold aria-[current=page]:text-sidebar-accent-foreground',
                focusRing,
            )}
        >
            <ItemIcon
                className="size-4.5 shrink-0 text-muted-foreground group-aria-[current=page]:text-sidebar-primary"
                aria-hidden="true"
            />
            <span className="truncate">{item.label}</span>
        </Link>
    );
}

const drawnChildren = (item: AdminNavItem) =>
    (item.children ?? []).filter((child) => !child.searchOnly);

/** An item with sub-entries: the link navigates, a button of its own folds them. */
function NavEntry({
    item,
    isOpen,
    onToggle,
    onNavigate,
}: {
    item: AdminNavItem;
    isOpen: boolean;
    onToggle: () => void;
    onNavigate?: () => void;
}) {
    const { t } = useTranslation();
    // The sidebar and the drawer draw the same tree: ids must differ.
    const listId = useId();
    const children = drawnChildren(item);

    if (children.length === 0) {
        return <NavLink item={item} onNavigate={onNavigate} />;
    }

    return (
        <div className="grid gap-px">
            <div className="flex items-center gap-px">
                <div className="grid min-w-0 flex-1">
                    <NavLink item={item} onNavigate={onNavigate} />
                </div>
                <button
                    type="button"
                    aria-expanded={isOpen}
                    aria-controls={listId}
                    aria-label={`${t('admin.shell.submenu')}: ${item.label}`}
                    onClick={onToggle}
                    className={cn(
                        'grid size-9.5 shrink-0 place-items-center rounded-md text-muted-foreground hover:bg-sidebar-accent hover:text-sidebar-accent-foreground max-md:size-11 pointer-coarse:size-11',
                        focusRing,
                    )}
                >
                    <ChevronRight
                        className={cn(
                            'size-3.5 transition-transform motion-reduce:transition-none',
                            isOpen && 'rotate-90',
                        )}
                        aria-hidden="true"
                    />
                </button>
            </div>
            <div id={listId} className="grid gap-px">
                {isOpen &&
                    children.map((child) => (
                        <Link
                            key={`${item.id}-${child.id}`}
                            href={child.href}
                            prefetch
                            onClick={onNavigate}
                            aria-current={child.isCurrent ? 'page' : undefined}
                            className={cn(
                                'flex h-9.5 items-center rounded-md pr-3 pl-10.5 font-[450] text-sidebar-foreground hover:bg-sidebar-accent hover:text-sidebar-accent-foreground max-md:h-11 pointer-coarse:h-11',
                                'aria-[current=page]:bg-sidebar-accent aria-[current=page]:font-semibold aria-[current=page]:text-sidebar-accent-foreground',
                                focusRing,
                            )}
                        >
                            <span className="truncate">{child.label}</span>
                        </Link>
                    ))}
            </div>
        </div>
    );
}

const NAV_GROUPS_KEY = 'admin-nav-groups';

function storedNavGroups(): Record<string, boolean> {
    try {
        return JSON.parse(
            window.localStorage.getItem(NAV_GROUPS_KEY) ?? '{}',
        ) as Record<string, boolean>;
    } catch {
        return {};
    }
}

const itemKey = (item: AdminNavItem) => `item:${item.id}`;

const holdsCurrentChild = (item: AdminNavItem) =>
    drawnChildren(item).some((child) => child.isCurrent);

function withoutChoice(
    choices: Record<string, boolean>,
    key: string,
): Record<string, boolean> {
    return Object.fromEntries(
        Object.entries(choices).filter(([id]) => id !== key),
    );
}

/** Which groups and items the administrator folded or unfolded, kept per browser. */
function useNavGroups(navGroups: AdminNavGroup[]) {
    const [choices, setChoices] = useState<Record<string, boolean>>({});
    const [isRestored, setIsRestored] = useState(false);
    const currentGroupId = navGroups.find((group) =>
        group.items.some((item) => item.isCurrent || holdsCurrentChild(item)),
    )?.id;
    const currentParent = navGroups
        .flatMap((group) => group.items)
        .find(holdsCurrentChild);
    const currentParentKey = currentParent && itemKey(currentParent);

    useEffect(() => {
        setChoices(storedNavGroups());
        setIsRestored(true);
    }, []);

    // Arriving on a page unfolds its group and its parent, even ones folded
    // earlier.
    useEffect(() => {
        if (currentGroupId) {
            setChoices((previous) => withoutChoice(previous, currentGroupId));
        }
    }, [currentGroupId]);

    useEffect(() => {
        if (currentParentKey) {
            setChoices((previous) => withoutChoice(previous, currentParentKey));
        }
    }, [currentParentKey]);

    return {
        /** The stored choices are applied: the tree has its final layout. */
        isRestored,
        isOpen: (group: AdminNavGroup) =>
            choices[group.id] ??
            (group.defaultOpen === true || group.id === currentGroupId),
        isItemOpen: (item: AdminNavItem) =>
            choices[itemKey(item)] ?? holdsCurrentChild(item),
        setOpen: (key: string, open: boolean) => {
            setChoices((previous) => ({ ...previous, [key]: open }));

            try {
                window.localStorage.setItem(
                    NAV_GROUPS_KEY,
                    JSON.stringify({ ...storedNavGroups(), [key]: open }),
                );
            } catch {
                // Private mode: the choice lasts until the page is reloaded.
            }
        },
    };
}

/**
 * Keeps the current entry visible in the scrolling nav: on mount and when it
 * changes. Only the nav scrolls (as `block: 'nearest'` would), so the page and
 * the focus stay where they are.
 */
function useCurrentInView(navGroups: AdminNavGroup[], isReady: boolean) {
    const navRef = useRef<HTMLElement>(null);
    const shownRef = useRef<string>(undefined);
    const currentKey = navGroups
        .flatMap((group) => group.items)
        .flatMap((item) => [
            ...(item.isCurrent ? [item.id] : []),
            ...drawnChildren(item)
                .filter((child) => child.isCurrent)
                .map((child) => `${item.id}/${child.id}`),
        ])[0];

    // Every render: a folded group draws its current link one render later.
    useEffect(() => {
        const nav = navRef.current;

        if (!isReady || !nav || shownRef.current === currentKey) {
            return;
        }

        const link = nav.querySelector('[aria-current="page"]');

        if (currentKey && !link) {
            return;
        }

        shownRef.current = currentKey;

        if (!link) {
            return;
        }

        const view = nav.getBoundingClientRect();
        const target = link.getBoundingClientRect();

        if (target.top < view.top) {
            nav.scrollTop -= view.top - target.top;
        } else if (target.bottom > view.bottom) {
            nav.scrollTop += target.bottom - view.bottom;
        }
    });

    return navRef;
}

type SidebarContentProps = Pick<
    AdminShellProps,
    'brandName' | 'brandSubtitle' | 'homeHref' | 'navGroups' | 'footerItems'
> & {
    onOpenCommand: () => void;
    onNavigate?: () => void;
    closeButton?: ReactNode;
};

function SidebarContent({
    brandName,
    brandSubtitle,
    homeHref,
    navGroups,
    footerItems,
    onOpenCommand,
    onNavigate,
    closeButton,
}: SidebarContentProps) {
    const { t } = useTranslation();
    const groups = useNavGroups(navGroups);
    const idPrefix = useId();
    const navRef = useCurrentInView(navGroups, groups.isRestored);

    const entry = (item: AdminNavItem) => (
        <NavEntry
            key={item.id}
            item={item}
            isOpen={groups.isItemOpen(item)}
            onToggle={() =>
                groups.setOpen(itemKey(item), !groups.isItemOpen(item))
            }
            onNavigate={onNavigate}
        />
    );

    return (
        <>
            <div className="flex h-(--admin-topbar-height) shrink-0 items-center gap-2.5 px-3">
                <Link
                    href={homeHref}
                    onClick={onNavigate}
                    className={cn(
                        'flex min-w-0 items-center gap-2.5 rounded-md',
                        focusRing,
                    )}
                >
                    <span
                        aria-hidden="true"
                        className="grid size-9 shrink-0 place-items-center rounded-md bg-sidebar-primary text-base font-semibold text-sidebar-primary-foreground"
                    >
                        {brandName.charAt(0)}
                    </span>
                    <span className="grid min-w-0 leading-tight">
                        <span className="truncate font-semibold text-sidebar-accent-foreground">
                            {brandName}
                        </span>
                        <span className="truncate text-xs text-muted-foreground">
                            {brandSubtitle}
                        </span>
                    </span>
                </Link>
                {closeButton}
            </div>

            <button
                type="button"
                onClick={onOpenCommand}
                aria-keyshortcuts="Meta+K Control+K"
                className={cn(
                    'mx-3 mt-1 mb-2 flex h-(--admin-control-height) shrink-0 items-center gap-2 rounded-md border border-border bg-card pr-2 pl-3 text-left text-muted-foreground hover:border-input',
                    focusRing,
                )}
            >
                <Search className="size-4 shrink-0" aria-hidden="true" />
                <span className="flex-1 truncate">
                    {t('admin.shell.search')}
                </span>
                <span
                    aria-hidden="true"
                    className="flex gap-0.5 max-md:hidden pointer-coarse:hidden"
                >
                    <Kbd>⌘</Kbd>
                    <Kbd>K</Kbd>
                </span>
            </button>

            <nav
                ref={navRef}
                aria-label={t('admin.shell.modulesLabel')}
                className="grid flex-1 content-start gap-2 overflow-y-auto px-3 pt-1 pb-3"
            >
                {navGroups.map((group) => {
                    const labelId = `${idPrefix}-${group.id}`;
                    const isOpen = !group.label || groups.isOpen(group);

                    return (
                        <div
                            key={group.id}
                            role={group.label ? 'group' : undefined}
                            aria-labelledby={group.label ? labelId : undefined}
                            className="grid gap-px"
                        >
                            {group.label && (
                                <button
                                    type="button"
                                    id={labelId}
                                    aria-expanded={isOpen}
                                    onClick={() =>
                                        groups.setOpen(group.id, !isOpen)
                                    }
                                    className={cn(
                                        'mt-1 flex h-8 items-center justify-between gap-2 rounded-md px-3 text-left text-xs font-medium text-text-subtle hover:bg-sidebar-accent hover:text-sidebar-accent-foreground max-md:h-11 pointer-coarse:h-11',
                                        focusRing,
                                    )}
                                >
                                    {group.label}
                                    <ChevronRight
                                        className={cn(
                                            'size-3.5 shrink-0 transition-transform motion-reduce:transition-none',
                                            isOpen && 'rotate-90',
                                        )}
                                        aria-hidden="true"
                                    />
                                </button>
                            )}
                            {isOpen && group.items.map(entry)}
                        </div>
                    );
                })}
            </nav>

            {footerItems.length > 0 && (
                <div className="grid shrink-0 gap-px border-t border-sidebar-border px-3 py-2">
                    {footerItems.map(entry)}
                </div>
            )}
        </>
    );
}

function Breadcrumbs({ items }: { items: AdminBreadcrumb[] }) {
    const { t } = useTranslation();

    if (items.length === 0) {
        return null;
    }

    return (
        <nav aria-label={t('admin.shell.breadcrumbLabel')} className="min-w-0">
            <ol className="flex min-w-0 items-center gap-1.5">
                {items.map((item, index) => {
                    const isLast = index === items.length - 1;

                    return (
                        <li
                            key={`${index}-${item.label}`}
                            className={cn(
                                'flex min-w-0 items-center gap-1.5 whitespace-nowrap text-muted-foreground',
                                index > 0 &&
                                    'before:text-text-subtle before:content-["/"] max-md:before:content-none',
                                !isLast && 'max-md:hidden',
                            )}
                        >
                            {isLast || !item.href ? (
                                <span
                                    aria-current={isLast ? 'page' : undefined}
                                    className="truncate font-medium text-foreground"
                                >
                                    {item.label}
                                </span>
                            ) : (
                                <Link
                                    href={item.href}
                                    className={cn(
                                        'rounded-sm underline-offset-[3px] hover:text-foreground hover:underline',
                                        focusRing,
                                    )}
                                >
                                    {item.label}
                                </Link>
                            )}
                        </li>
                    );
                })}
            </ol>
        </nav>
    );
}

function UserMenu({
    user,
    profileHref,
    logoutHref,
}: Pick<AdminShellProps, 'user' | 'profileHref' | 'logoutHref'>) {
    const { t, locale, availableLocales } = useTranslation();
    const { appearance, updateAppearance } = useAppearance();
    const { isPending, changeLocale } = useAdminLocaleChange();
    const getInitials = useInitials();

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <button
                    type="button"
                    aria-label={`${t('a11y.userMenu')}: ${user.name}`}
                    className={cn(
                        'flex h-11 min-w-11 shrink-0 items-center justify-center gap-2.5 rounded-md pr-2 pl-1.5 text-left hover:bg-accent data-[state=open]:bg-accent max-md:px-0',
                        focusRing,
                    )}
                >
                    <span
                        aria-hidden="true"
                        className="grid size-8 shrink-0 place-items-center rounded-full bg-sidebar-accent text-xs font-semibold text-sidebar-accent-foreground"
                    >
                        {getInitials(user.name)}
                    </span>
                    <span className="grid leading-tight max-md:hidden">
                        <span className="text-(length:--admin-text-sm) font-medium">
                            {user.name}
                        </span>
                        {user.roleLabel && (
                            <span className="text-xs text-muted-foreground">
                                {user.roleLabel}
                            </span>
                        )}
                    </span>
                    <ChevronDown
                        className="size-3.5 text-muted-foreground max-md:hidden"
                        aria-hidden="true"
                    />
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="end"
                sideOffset={4}
                className="w-64 shadow-(--admin-shadow-overlay)"
            >
                <DropdownMenuLabel className="grid font-normal">
                    <span className="font-medium">{user.name}</span>
                    <span className="truncate text-xs text-muted-foreground">
                        {user.roleLabel
                            ? `${user.email} · ${user.roleLabel}`
                            : user.email}
                    </span>
                </DropdownMenuLabel>
                <DropdownMenuSeparator />
                <DropdownMenuItem asChild>
                    <Link
                        href={profileHref}
                        className="w-full pointer-coarse:min-h-11"
                    >
                        <UserIcon aria-hidden="true" />
                        {t('nav.profile')}
                    </Link>
                </DropdownMenuItem>
                <DropdownMenuSeparator />
                <DropdownMenuLabel className="text-xs font-medium text-text-subtle">
                    {t('admin.shell.theme')}
                </DropdownMenuLabel>
                <DropdownMenuRadioGroup
                    value={appearance}
                    onValueChange={(value) =>
                        updateAppearance(value as Appearance)
                    }
                >
                    {themeModes.map(({ value, icon: ModeIcon, labelKey }) => (
                        <DropdownMenuRadioItem
                            key={value}
                            value={value}
                            onSelect={(event) => event.preventDefault()}
                            className="pointer-coarse:min-h-11"
                        >
                            <ModeIcon aria-hidden="true" />
                            {t(labelKey)}
                        </DropdownMenuRadioItem>
                    ))}
                </DropdownMenuRadioGroup>
                {availableLocales.length > 1 && (
                    <>
                        <DropdownMenuSeparator />
                        <DropdownMenuLabel className="text-xs font-medium text-text-subtle">
                            {t('admin.shell.language')}
                        </DropdownMenuLabel>
                        <DropdownMenuRadioGroup
                            value={locale}
                            onValueChange={changeLocale}
                        >
                            {availableLocales.map((option) => (
                                <DropdownMenuRadioItem
                                    key={option.code}
                                    value={option.code}
                                    disabled={isPending}
                                    className="pointer-coarse:min-h-11"
                                >
                                    {option.native}
                                </DropdownMenuRadioItem>
                            ))}
                        </DropdownMenuRadioGroup>
                    </>
                )}
                <DropdownMenuSeparator />
                <DropdownMenuItem asChild>
                    <Link
                        href={logoutHref}
                        as="button"
                        onClick={() => {
                            document.body.style.removeProperty(
                                'pointer-events',
                            );
                            router.flushAll();
                        }}
                        data-test="logout-button"
                        className="w-full text-status-danger focus:text-status-danger pointer-coarse:min-h-11 [&_svg]:text-current"
                    >
                        <LogOut aria-hidden="true" />
                        {t('nav.logout')}
                    </Link>
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

/**
 * Admin panel frame from the approved mockup: fixed sidebar on desktop,
 * a modal drawer below 768 px, topbar with breadcrumbs and user menu, and
 * the ⌘K / Ctrl+K command palette built from the same navigation data.
 */
export function AdminShell({
    brandName,
    brandSubtitle,
    homeHref,
    siteHref,
    navGroups,
    footerItems,
    breadcrumbs,
    user,
    profileHref,
    logoutHref,
    commandSearch,
    commandItems: extraCommandItems = [],
    notifications,
    children,
}: AdminShellProps) {
    const returnFocus = useReturnFocus();
    const { t } = useTranslation();
    const [isDrawerOpen, setIsDrawerOpen] = useState(false);
    const [isCommandOpen, setIsCommandOpen] = useState(false);

    useEffect(() => {
        const handleKeyDown = (event: globalThis.KeyboardEvent) => {
            if (
                (event.metaKey || event.ctrlKey) &&
                event.key.toLowerCase() === 'k'
            ) {
                event.preventDefault();
                setIsDrawerOpen(false);
                setIsCommandOpen((open) => !open);
            }
        };

        document.addEventListener('keydown', handleKeyDown);

        return () => document.removeEventListener('keydown', handleKeyDown);
    }, []);

    const openCommand = () => {
        setIsDrawerOpen(false);
        setIsCommandOpen(true);
    };

    const navigationGroupLabel = t('admin.command.navigation');
    const commandItems: CommandPaletteItem[] = [
        ...navGroups.flatMap((group) => group.items),
        ...footerItems,
    ].flatMap((item) => [
        {
            id: item.id,
            label: item.label,
            group: navigationGroupLabel,
            href: item.href,
            icon: item.icon,
            keywords: item.keywords,
        },
        ...(item.children ?? []).map((child) => ({
            id: `${item.id}-${child.id}`,
            label: child.label,
            group: navigationGroupLabel,
            description: item.label,
            href: child.href,
            icon: item.icon,
            keywords: child.keywords,
            searchOnly: child.searchOnly,
        })),
    ]);
    commandItems.push(...extraCommandItems);

    const sidebarProps = {
        brandName,
        brandSubtitle,
        homeHref,
        navGroups,
        footerItems,
        onOpenCommand: openCommand,
    };

    return (
        <div className="flex min-h-svh bg-background text-foreground">
            <a
                href="#admin-main"
                className="sr-only z-50 rounded-md bg-card px-3 py-2 text-foreground focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:ring-2 focus:ring-ring"
            >
                {t('a11y.skipToContent')}
            </a>

            <aside
                aria-label={t('admin.shell.sidebarLabel')}
                className="sticky top-0 flex h-svh w-(--admin-sidebar-width) shrink-0 flex-col border-r border-sidebar-border bg-sidebar text-sidebar-foreground max-md:hidden"
            >
                <SidebarContent {...sidebarProps} />
            </aside>

            <DialogPrimitive.Root
                open={isDrawerOpen}
                onOpenChange={setIsDrawerOpen}
            >
                <DialogPrimitive.Portal>
                    <DialogPrimitive.Overlay className="fixed inset-0 z-50 bg-overlay data-[state=open]:animate-in data-[state=open]:fade-in-0 motion-reduce:animate-none md:hidden" />
                    <DialogPrimitive.Content
                        onOpenAutoFocus={returnFocus.onOpenAutoFocus}
                        onCloseAutoFocus={returnFocus.onCloseAutoFocus}
                        aria-describedby={undefined}
                        className="fixed inset-y-0 left-0 z-50 flex w-72 max-w-[85vw] flex-col bg-sidebar text-sidebar-foreground shadow-(--admin-shadow-overlay) data-[state=open]:animate-in data-[state=open]:slide-in-from-left motion-reduce:animate-none md:hidden"
                    >
                        <DialogPrimitive.Title className="sr-only">
                            {t('admin.shell.sidebarLabel')}
                        </DialogPrimitive.Title>
                        <SidebarContent
                            {...sidebarProps}
                            onNavigate={() => setIsDrawerOpen(false)}
                            closeButton={
                                <DialogPrimitive.Close
                                    aria-label={t('a11y.closeMenu')}
                                    className={cn(
                                        'ml-auto grid size-11 shrink-0 place-items-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground',
                                        focusRing,
                                    )}
                                >
                                    <X className="size-4" aria-hidden="true" />
                                </DialogPrimitive.Close>
                            }
                        />
                    </DialogPrimitive.Content>
                </DialogPrimitive.Portal>
            </DialogPrimitive.Root>

            <div className="flex min-w-0 flex-1 flex-col">
                <header className="sticky top-0 z-30 flex h-(--admin-topbar-height) shrink-0 items-center gap-2 border-b border-border bg-background pr-4 pl-(--admin-page-gutter) max-md:gap-1 max-md:pr-2">
                    <button
                        type="button"
                        onClick={() => setIsDrawerOpen(true)}
                        aria-label={t('a11y.openMenu')}
                        aria-expanded={isDrawerOpen}
                        className={cn(
                            '-ml-2 grid size-(--admin-control-height) shrink-0 place-items-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground md:hidden',
                            focusRing,
                        )}
                    >
                        <Menu className="size-4" aria-hidden="true" />
                    </button>
                    <Breadcrumbs items={breadcrumbs} />
                    <div className="ml-auto flex items-center gap-1">
                        <button
                            type="button"
                            onClick={openCommand}
                            aria-label={t('admin.shell.openSearch')}
                            aria-keyshortcuts="Meta+K Control+K"
                            className={cn(
                                'grid size-(--admin-control-height) place-items-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground md:hidden',
                                focusRing,
                            )}
                        >
                            <Search className="size-4" aria-hidden="true" />
                        </button>
                        <a
                            href={siteHref}
                            target="_blank"
                            rel="noopener"
                            className={cn(
                                'flex h-(--admin-control-height) min-w-(--admin-control-height) items-center justify-center gap-2 rounded-md text-muted-foreground hover:bg-accent hover:text-foreground md:px-2.5',
                                focusRing,
                            )}
                        >
                            <ExternalLink
                                className="size-4"
                                aria-hidden="true"
                            />
                            <span className="max-md:sr-only">
                                {t('admin.shell.viewSite')}
                            </span>
                            <span className="sr-only">
                                {' '}
                                ({t('a11y.opensInNewTab')})
                            </span>
                        </a>
                        {notifications && (
                            <NotificationCenter {...notifications} />
                        )}
                        <UserMenu
                            user={user}
                            profileHref={profileHref}
                            logoutHref={logoutHref}
                        />
                    </div>
                </header>

                <main
                    id="admin-main"
                    tabIndex={-1}
                    className="min-w-0 flex-1 px-(--admin-page-gutter) pt-6 pb-8 outline-none max-md:pt-4"
                >
                    {children}
                </main>
            </div>

            <CommandPalette
                open={isCommandOpen}
                onOpenChange={setIsCommandOpen}
                items={commandItems}
                search={commandSearch}
            />
        </div>
    );
}
