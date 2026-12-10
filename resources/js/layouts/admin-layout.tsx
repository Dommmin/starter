import { usePage } from '@inertiajs/react';
import {
    CircleHelp,
    ClipboardList,
    Newspaper,
    Palette,
    FileText,
    History,
    ListChecks,
    Images,
    ListOrdered,
    Megaphone,
    LayoutGrid,
    LayoutTemplate,
    ListTree,
    Waypoints,
    Mail,
    Settings,
    ServerCog,
    SlidersHorizontal,
    Tags,
    Trash2,
    Users,
    Boxes,
    MessageSquare,
    ChartNoAxesColumn,
} from 'lucide-react';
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
import { logout } from '@/routes';
import { index as adminIndex } from '@/routes/admin';
import { index as articlesIndex } from '@/routes/admin/articles';
import { index as auditIndex } from '@/routes/admin/audit';
import { index as contactIndex } from '@/routes/admin/contact';
import { index as contactFormsIndex } from '@/routes/admin/contact-forms';
import { index as commentsIndex } from '@/routes/admin/comments';
import { index as faqsIndex } from '@/routes/admin/faqs';
import { index as homeSectionsIndex } from '@/routes/admin/home-sections';
import { index as mediaIndex } from '@/routes/admin/media';
import { index as navigationIndex } from '@/routes/admin/navigation';
import { index as newsletterIndex } from '@/routes/admin/newsletter';
import { index as pagesIndex } from '@/routes/admin/pages';
import { index as qualityIndex } from '@/routes/admin/quality';
import { index as searchStatsIndex } from '@/routes/admin/search-stats';
import { index as redirectsIndex } from '@/routes/admin/redirects';
import { edit as siteSettingsEdit } from '@/routes/admin/site-settings';
import { index as systemIndex } from '@/routes/admin/system';
import { index as tagsIndex } from '@/routes/admin/tags';
import { index as articleCtasIndex } from '@/routes/admin/article-ctas';
import { index as articleSeriesIndex } from '@/routes/admin/article-series';
import { index as trashIndex } from '@/routes/admin/trash';
import { index as usersIndex } from '@/routes/admin/users';
import { index as servicesIndex } from '@/routes/admin/services';
import { index as projectsIndex } from '@/routes/admin/projects';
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
    const { auth, site, designSystemUrl, demo, disabledModules } =
        usePage().props;
    const { currentUrl, isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();

    const section = (
        id: string,
        label: string,
        href: AdminNavItem['href'],
        icon: AdminNavItem['icon'],
    ): AdminNavItem => ({
        id,
        label,
        href,
        icon,
        isCurrent: isCurrentOrParentUrl(href),
    });

    const navGroups: AdminNavGroup[] = [
        {
            id: 'dashboard',
            items: [
                {
                    id: 'dashboard',
                    label: t('admin.dashboard'),
                    href: adminIndex(),
                    icon: LayoutGrid,
                    isCurrent: isCurrentUrl(adminIndex()),
                },
            ],
        },
        {
            id: 'content',
            label: t('admin.nav.content'),
            items: [
                section(
                    'pages',
                    t('admin.pages.navLabel'),
                    pagesIndex(),
                    FileText,
                ),
                section(
                    'articles',
                    t('admin.articles.navLabel'),
                    articlesIndex(),
                    Newspaper,
                ),
                section(
                    'article-series',
                    t('admin.articleSeries.navLabel'),
                    articleSeriesIndex(),
                    ListOrdered,
                ),
                section(
                    'article-ctas',
                    t('admin.articleCtas.navLabel'),
                    articleCtasIndex(),
                    Megaphone,
                ),
                section('tags', t('admin.tags.navLabel'), tagsIndex(), Tags),
                section(
                    'media',
                    t('admin.media.navLabel'),
                    mediaIndex(),
                    Images,
                ),
                ...(disabledModules?.includes('comments')
                    ? []
                    : [
                          section(
                              'comments',
                              t('admin.comments.navLabel'),
                              commentsIndex(),
                              MessageSquare,
                          ),
                      ]),
                // The list holds readers' addresses: administrators only.
                ...(disabledModules?.includes('newsletter') ||
                !auth.can.manageNewsletter
                    ? []
                    : [
                          section(
                              'newsletter',
                              t('admin.newsletter.navLabel'),
                              newsletterIndex(),
                              Mail,
                          ),
                      ]),
                ...(disabledModules?.includes('faq')
                    ? []
                    : [
                          section(
                              'faqs',
                              t('admin.faqs.navLabel'),
                              faqsIndex(),
                              CircleHelp,
                          ),
                      ]),
                section(
                    'navigation',
                    t('admin.navigation.navLabel'),
                    navigationIndex(),
                    ListTree,
                ),
                section(
                    'home-sections',
                    t('admin.homeSections.navLabel'),
                    homeSectionsIndex(),
                    LayoutTemplate,
                ),
                ...(auth.can.manageTrash
                    ? [
                          section(
                              'trash',
                              t('admin.trash.navLabel'),
                              trashIndex(),
                              Trash2,
                          ),
                      ]
                    : []),
                section(
                    'services',
                    t('admin.services.navLabel'),
                    servicesIndex(),
                    Boxes,
                ),
                section(
                    'projects',
                    t('admin.projects.navLabel'),
                    projectsIndex(),
                    Boxes,
                ),
                // app:make-resource: new navigation items
                section(
                    'search-stats',
                    t('admin.searchStats.navLabel'),
                    searchStatsIndex(),
                    ChartNoAxesColumn,
                ),
                section(
                    'quality',
                    t('admin.quality.navLabel'),
                    qualityIndex(),
                    ListChecks,
                ),
            ],
        },
        {
            id: 'communication',
            label: t('admin.nav.communication'),
            items: [
                ...(auth.can.viewContactMessages
                    ? [
                          section(
                              'contact',
                              t('admin.contact.navLabel'),
                              contactIndex(),
                              Mail,
                          ),
                      ]
                    : []),
                ...(auth.can.manageSiteSettings
                    ? [
                          section(
                              'contact-forms',
                              t('admin.contactForms.navLabel'),
                              contactFormsIndex(),
                              ClipboardList,
                          ),
                      ]
                    : []),
            ],
        },
        {
            id: 'system',
            label: t('admin.nav.system'),
            items: [
                ...(auth.can.manageUsers
                    ? [
                          section(
                              'users',
                              t('admin.users.title'),
                              usersIndex(),
                              Users,
                          ),
                      ]
                    : []),
                ...(auth.can.viewAudit
                    ? [
                          section(
                              'audit',
                              t('admin.audit.navLabel'),
                              auditIndex(),
                              History,
                          ),
                      ]
                    : []),
                ...(auth.can.manageSiteSettings
                    ? [
                          ...(auth.can.manageRedirects
                              ? [
                                    section(
                                        'redirects',
                                        t('admin.redirects.navLabel'),
                                        redirectsIndex(),
                                        Waypoints,
                                    ),
                                ]
                              : []),
                          section(
                              'site-settings',
                              t('admin.nav.siteSettings'),
                              siteSettingsEdit(),
                              SlidersHorizontal,
                          ),
                          section(
                              'system',
                              t('admin.platformBadge'),
                              systemIndex(),
                              ServerCog,
                          ),
                      ]
                    : []),
            ],
        },
        {
            id: 'developer',
            label: t('admin.nav.developer'),
            items: designSystemUrl
                ? [
                      section(
                          'design-system',
                          t('admin.designSystem.navLabel'),
                          designSystemUrl,
                          Palette,
                      ),
                  ]
                : [],
        },
    ].filter((group) => group.items.length > 0);

    const footerItems: AdminNavItem[] = [
        {
            id: 'settings',
            label: t('admin.nav.settings'),
            href: editProfile(),
            icon: Settings,
            isCurrent: currentUrl.startsWith('/settings'),
        },
    ];

    const shellBreadcrumbs: AdminBreadcrumb[] = breadcrumbs.map(
        (item, index) => ({
            label: item.title.includes('.') ? t(item.title) : item.title,
            href: index < breadcrumbs.length - 1 ? item.href : undefined,
        }),
    );

    const roleLabel =
        auth.user.role === 'admin'
            ? t('admin.shell.roleAdmin')
            : auth.user.role === 'editor'
              ? t('admin.shell.roleEditor')
              : undefined;

    return (
        <AdminShell
            brandName={site?.name ?? appName}
            brandSubtitle={t('admin.nav.subtitle')}
            homeHref={adminIndex()}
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
