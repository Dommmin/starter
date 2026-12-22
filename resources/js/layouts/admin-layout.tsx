import { usePage } from '@inertiajs/react';
import {
    Briefcase,
    CircleHelp,
    Inbox,
    KeyRound,
    ClipboardList,
    Newspaper,
    Palette,
    FileDown,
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
    ServerCog,
    SlidersHorizontal,
    Sparkles,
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
import { home, logout } from '@/routes';
import { index as adminIndex } from '@/routes/admin';
import {
    chat as assistantChat,
    settings as assistantSettings,
} from '@/routes/admin/assistant';
import { index as articlesIndex } from '@/routes/admin/articles';
import { index as auditIndex } from '@/routes/admin/audit';
import { index as contactIndex } from '@/routes/admin/contact';
import { index as contactFormsIndex } from '@/routes/admin/contact-forms';
import { index as commentsIndex } from '@/routes/admin/comments';
import { index as faqsIndex } from '@/routes/admin/faqs';
import { index as homeSectionsIndex } from '@/routes/admin/home-sections';
import { index as mediaIndex } from '@/routes/admin/media';
import { index as navigationIndex } from '@/routes/admin/navigation';
import { index as leadMagnetsIndex } from '@/routes/admin/lead-magnets';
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
    const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();

    const section = (
        id: string,
        label: string,
        href: AdminNavItem['href'],
        icon: AdminNavItem['icon'],
        children?: AdminNavItem['children'],
    ): AdminNavItem => ({
        id,
        label,
        href,
        icon,
        isCurrent: isCurrentOrParentUrl(href),
        children,
    });

    const when = (condition: unknown, item: AdminNavItem) =>
        condition ? [item] : [];
    const enabled = (module: string) => !disabledModules?.includes(module);

    // Sections of the site settings screen: found by the palette, not drawn in the sidebar.
    const siteSettingsChildren: AdminNavItem['children'] = [
        'theme',
        'general',
        'appearance',
        'contact',
        'hours',
        'social',
        'seo',
        'notifications',
        'article',
        'announcement',
    ].map((id) => ({
        id,
        label:
            id === 'theme'
                ? t('admin.themes.title')
                : t(`admin.siteSettings.sections.${id}.title`),
        href: `${siteSettingsEdit().url}#section-${id}`,
    }));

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
            id: 'assistant',
            label: t('admin.nav.ai'),
            defaultOpen: true,
            items: [
                ...when(
                    auth.can.useAssistantChat,
                    section(
                        'assistant',
                        t('admin.assistant.chat.navLabel'),
                        assistantChat(),
                        Sparkles,
                    ),
                ),
                ...when(
                    auth.can.manageSiteSettings,
                    section(
                        'assistant-settings',
                        t('admin.ai.navLabel'),
                        assistantSettings(),
                        KeyRound,
                    ),
                ),
            ],
        },
        {
            id: 'blog',
            label: t('admin.nav.blog'),
            defaultOpen: true,
            items: [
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
                section('tags', t('admin.tags.navLabel'), tagsIndex(), Tags),
                section(
                    'article-ctas',
                    t('admin.articleCtas.navLabel'),
                    articleCtasIndex(),
                    Megaphone,
                ),
                ...when(
                    enabled('comments'),
                    section(
                        'comments',
                        t('admin.comments.navLabel'),
                        commentsIndex(),
                        MessageSquare,
                    ),
                ),
            ],
        },
        {
            id: 'website',
            label: t('admin.nav.website'),
            defaultOpen: true,
            items: [
                section(
                    'pages',
                    t('admin.pages.navLabel'),
                    pagesIndex(),
                    FileText,
                ),
                section(
                    'home-sections',
                    t('admin.homeSections.navLabel'),
                    homeSectionsIndex(),
                    LayoutTemplate,
                ),
                section(
                    'navigation',
                    t('admin.navigation.navLabel'),
                    navigationIndex(),
                    ListTree,
                ),
                section(
                    'media',
                    t('admin.media.navLabel'),
                    mediaIndex(),
                    Images,
                ),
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
                    Briefcase,
                ),
                ...when(
                    enabled('faq'),
                    section(
                        'faqs',
                        t('admin.faqs.navLabel'),
                        faqsIndex(),
                        CircleHelp,
                    ),
                ),
                // app:make-resource: new navigation items
            ],
        },
        {
            id: 'communication',
            label: t('admin.nav.communication'),
            defaultOpen: true,
            items: [
                ...when(
                    auth.can.viewContactMessages,
                    section(
                        'contact',
                        t('admin.contact.navLabel'),
                        contactIndex(),
                        Inbox,
                    ),
                ),
                ...when(
                    auth.can.manageSiteSettings,
                    section(
                        'contact-forms',
                        t('admin.contactForms.navLabel'),
                        contactFormsIndex(),
                        ClipboardList,
                    ),
                ),
                // The list holds readers' addresses: administrators only.
                ...when(
                    enabled('newsletter') && auth.can.manageNewsletter,
                    section(
                        'newsletter',
                        t('admin.newsletter.navLabel'),
                        newsletterIndex(),
                        Mail,
                    ),
                ),
                // Materials are part of the newsletter list of readers.
                ...when(
                    enabled('lead_magnets') && auth.can.manageNewsletter,
                    section(
                        'lead-magnets',
                        t('admin.leadMagnets.navLabel'),
                        leadMagnetsIndex(),
                        FileDown,
                    ),
                ),
            ],
        },
        {
            id: 'seo',
            label: t('admin.nav.seo'),
            items: [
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
                ...when(
                    auth.can.manageSiteSettings && auth.can.manageRedirects,
                    section(
                        'redirects',
                        t('admin.redirects.navLabel'),
                        redirectsIndex(),
                        Waypoints,
                    ),
                ),
            ],
        },
        {
            id: 'system',
            label: t('admin.nav.system'),
            items: [
                ...when(
                    auth.can.manageSiteSettings,
                    section(
                        'site-settings',
                        t('admin.nav.siteSettings'),
                        siteSettingsEdit(),
                        SlidersHorizontal,
                        siteSettingsChildren,
                    ),
                ),
                ...when(
                    auth.can.manageUsers,
                    section(
                        'users',
                        t('admin.users.title'),
                        usersIndex(),
                        Users,
                    ),
                ),
                ...when(
                    auth.can.viewAudit,
                    section(
                        'audit',
                        t('admin.audit.navLabel'),
                        auditIndex(),
                        History,
                    ),
                ),
                ...when(
                    auth.can.manageSiteSettings,
                    section(
                        'system',
                        t('admin.platformBadge'),
                        systemIndex(),
                        ServerCog,
                    ),
                ),
                ...(designSystemUrl
                    ? [
                          section(
                              'design-system',
                              t('admin.designSystem.navLabel'),
                              designSystemUrl,
                              Palette,
                          ),
                      ]
                    : []),
            ],
        },
    ].filter((group) => group.items.length > 0);

    const footerItems: AdminNavItem[] = when(
        auth.can.manageTrash,
        section('trash', t('admin.trash.navLabel'), trashIndex(), Trash2),
    );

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
