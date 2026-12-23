<?php

namespace App\Enums;

/**
 * Closed set of panel permissions. Every policy checks one of these
 * abilities, so an ability that is not granted is denied by default.
 *
 * The names follow `{resource}.{ability}`; they never collide with the
 * policy method names (`viewAny`, `update`, ...), which the Gate resolves
 * through the model policies.
 */
enum Permission: string
{
    case PanelAccess = 'panel.access';
    case HorizonView = 'horizon.view';

    case PagesViewAny = 'pages.view_any';
    case PagesView = 'pages.view';
    case PagesCreate = 'pages.create';
    case PagesUpdate = 'pages.update';
    case PagesPreview = 'pages.preview';
    case PagesPublish = 'pages.publish';
    case PagesDelete = 'pages.delete';
    case PagesViewTrashed = 'pages.view_trashed';
    case PagesRestore = 'pages.restore';
    case PagesForceDelete = 'pages.force_delete';

    case ArticlesViewAny = 'articles.view_any';
    case ArticlesView = 'articles.view';
    case ArticlesCreate = 'articles.create';
    case ArticlesUpdate = 'articles.update';
    case ArticlesPreview = 'articles.preview';
    case ArticlesPublish = 'articles.publish';
    case ArticlesDelete = 'articles.delete';
    case ArticlesViewTrashed = 'articles.view_trashed';
    case ArticlesRestore = 'articles.restore';
    case ArticlesForceDelete = 'articles.force_delete';

    case FaqsViewAny = 'faqs.view_any';
    case FaqsView = 'faqs.view';
    case FaqsCreate = 'faqs.create';
    case FaqsUpdate = 'faqs.update';
    case FaqsDelete = 'faqs.delete';
    case FaqsImport = 'faqs.import';

    case TagsViewAny = 'tags.view_any';
    case TagsView = 'tags.view';
    case TagsCreate = 'tags.create';
    case TagsUpdate = 'tags.update';
    case TagsDelete = 'tags.delete';
    case TagsImport = 'tags.import';

    case MenuItemsViewAny = 'menu_items.view_any';
    case MenuItemsView = 'menu_items.view';
    case MenuItemsCreate = 'menu_items.create';
    case MenuItemsUpdate = 'menu_items.update';
    case MenuItemsReorder = 'menu_items.reorder';
    case MenuItemsDelete = 'menu_items.delete';

    case HomeSectionsViewAny = 'home_sections.view_any';
    case HomeSectionsView = 'home_sections.view';
    case HomeSectionsUpdate = 'home_sections.update';
    case HomeSectionsReorder = 'home_sections.reorder';

    case MediaAssetsViewAny = 'media_assets.view_any';
    case MediaAssetsView = 'media_assets.view';
    case MediaAssetsCreate = 'media_assets.create';
    case MediaAssetsUpdate = 'media_assets.update';
    case MediaAssetsDelete = 'media_assets.delete';

    case ContactMessagesViewAny = 'contact_messages.view_any';
    case ContactMessagesView = 'contact_messages.view';
    case ContactMessagesUpdate = 'contact_messages.update';
    case ContactMessagesRetry = 'contact_messages.retry';
    case ContactMessagesDelete = 'contact_messages.delete';
    case ContactMessagesExport = 'contact_messages.export';

    case ContactFormsViewAny = 'contact_forms.view_any';
    case ContactFormsCreate = 'contact_forms.create';
    case ContactFormsUpdate = 'contact_forms.update';
    case ContactFormsDelete = 'contact_forms.delete';

    case SiteSettingsView = 'site_settings.view';
    case SiteSettingsUpdate = 'site_settings.update';

    case ProjectsViewAny = 'projects.view_any';
    case ProjectsCreate = 'projects.create';
    case ProjectsUpdate = 'projects.update';
    case ProjectsDelete = 'projects.delete';

    case ServicesViewAny = 'services.view_any';
    case ServicesCreate = 'services.create';
    case ServicesUpdate = 'services.update';
    case ServicesDelete = 'services.delete';

    case RedirectsViewAny = 'redirects.view_any';
    case RedirectsCreate = 'redirects.create';
    case RedirectsUpdate = 'redirects.update';
    case RedirectsDelete = 'redirects.delete';
    case RedirectsImport = 'redirects.import';

    case CommentsViewAny = 'comments.view_any';
    case CommentsModerate = 'comments.moderate';
    case CommentsDelete = 'comments.delete';

    case NewsletterViewAny = 'newsletter.view_any';
    case NewsletterDelete = 'newsletter.delete';
    case NewsletterExport = 'newsletter.export';
    case NewsletterUpdate = 'newsletter.update';
    case NewsletterSend = 'newsletter.send';

    case AuditLogsViewAny = 'audit_logs.view_any';

    case UsersViewAny = 'users.view_any';
    case UsersCreate = 'users.create';
    case UsersUpdate = 'users.update';
    case UsersDelete = 'users.delete';

    case RolesManage = 'roles.manage';

    case ThemesAdvanced = 'themes.advanced';

    /**
     * Permissions for whoever builds the site. No role holds them, not even
     * the administrator, and the role editor does not offer them: only
     * `app:user-permission` gives one, directly to an account.
     *
     * @return list<self>
     */
    public static function reserved(): array
    {
        return [self::ThemesAdvanced];
    }
}
