import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Alert, AdminShell, Stack } from '@/design-system/primitives';
import type {
    AdminBreadcrumb,
    AdminNavGroup,
    AdminNavItem,
} from '@/design-system/primitives';
import { useAdminSearch } from '@/hooks/use-admin-search';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useNotificationCenter } from '@/hooks/use-notification-center';
import { useTranslation } from '@/i18n';
import { adminMenuIcon } from '@/lib/admin-menu-icons';
import { home, logout } from '@/routes';
import { index as adminIndex } from '@/routes/admin';
import { edit as editProfile } from '@/routes/profile';
import type { BreadcrumbItem } from '@/types';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

export default function AdminLayout({
    breadcrumbs = [],
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    children: ReactNode;
}) {
    const { t } = useTranslation();
    const commandSearch = useAdminSearch();
    const notifications = useNotificationCenter();
    const { auth, site, demo, adminMenu } = usePage().props;
    const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();

    // Built and filtered by the server (`App\Support\AdminMenu`).
    const groups = adminMenu?.groups ?? [];
    const footer = adminMenu?.footer ?? [];

    // The most specific match is the current entry; the dashboard is the
    // parent of every panel address, so it only matches its own.
    const current = [...groups.flatMap((group) => group.items), ...footer]
        .flatMap((item) => [
            item,
            ...item.children.filter((child) => !child.searchOnly),
        ])
        .filter(({ href }) =>
            href === adminIndex().url
                ? isCurrentUrl(href)
                : isCurrentOrParentUrl(href),
        )
        .sort((first, second) => second.href.length - first.href.length)[0];

    const navItem = (
        item: App.Data.Admin.Menu.AdminMenuItemData,
    ): AdminNavItem => ({
        id: item.id,
        label: item.label,
        href: item.href,
        icon: adminMenuIcon(item.icon),
        keywords: item.keywords,
        isCurrent: item === current,
        children: item.children.map((child) => ({
            id: child.id,
            label: child.label,
            href: child.href,
            keywords: child.keywords,
            searchOnly: child.searchOnly,
            isCurrent: child === current,
        })),
    });

    const navGroups: AdminNavGroup[] = groups.map((group) => ({
        id: group.id,
        label: group.label ?? undefined,
        defaultOpen: group.defaultOpen,
        items: group.items.map(navItem),
    }));
    const footerItems = footer.map(navItem);

    const shellBreadcrumbs: AdminBreadcrumb[] = breadcrumbs.map(
        (item, index) => ({
            label: item.title.includes('.') ? t(item.title) : item.title,
            href: index < breadcrumbs.length - 1 ? item.href : undefined,
        }),
    );

    const roleLabel = auth.user.role
        ? t(`admin.users.role.${auth.user.role}`)
        : undefined;

    return (
        <AdminShell
            brandName={site?.name ?? appName}
            brandSubtitle={t('admin.nav.subtitle')}
            homeHref={adminIndex()}
            siteHref={home.url()}
            navGroups={navGroups}
            footerItems={footerItems}
            breadcrumbs={shellBreadcrumbs}
            user={{
                name: auth.user.name,
                email: auth.user.email,
                roleLabel,
            }}
            profileHref={editProfile()}
            logoutHref={logout()}
            commandSearch={commandSearch}
            notifications={notifications}
        >
            {demo ? (
                <Stack gap="default">
                    <Alert tone="neutral" title={t('demo.banner')} />
                    {children}
                </Stack>
            ) : (
                children
            )}
        </AdminShell>
    );
}
