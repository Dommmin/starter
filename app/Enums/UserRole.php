<?php

namespace App\Enums;

/**
 * The panel roles stored in the database (`roles.name`). A role is a fixed
 * bundle of permissions (see {@see self::permissions()}); the permissions
 * themselves are what the policies check.
 *
 * A viewer reads content in the panel without changing anything (owner
 * decision 2026-10-16, wave 5).
 */
enum UserRole: string
{
    case Admin = 'admin';
    case Editor = 'editor';
    case Viewer = 'viewer';

    /**
     * The permissions granted by the role.
     *
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            // Everything a role may hold; see Permission::reserved().
            self::Admin => array_values(array_filter(
                Permission::cases(),
                fn (Permission $permission): bool => ! in_array($permission, Permission::reserved(), true),
            )),
            self::Editor => [
                Permission::PanelAccess,
                Permission::CommentsViewAny,
                Permission::CommentsModerate,
                Permission::CommentsDelete,
                Permission::PagesViewAny,
                Permission::PagesView,
                Permission::PagesCreate,
                Permission::PagesUpdate,
                Permission::PagesPreview,
                Permission::PagesPublish,
                Permission::ArticlesViewAny,
                Permission::ArticlesView,
                Permission::ArticlesCreate,
                Permission::ArticlesUpdate,
                Permission::ArticlesPreview,
                Permission::ArticlesPublish,
                Permission::FaqsViewAny,
                Permission::FaqsView,
                Permission::FaqsCreate,
                Permission::FaqsUpdate,
                Permission::TagsViewAny,
                Permission::TagsView,
                Permission::TagsCreate,
                Permission::TagsUpdate,
                Permission::MenuItemsViewAny,
                Permission::MenuItemsView,
                Permission::MenuItemsCreate,
                Permission::MenuItemsUpdate,
                Permission::MenuItemsReorder,
                Permission::MenuItemsDelete,
                Permission::HomeSectionsViewAny,
                Permission::HomeSectionsView,
                Permission::HomeSectionsUpdate,
                Permission::HomeSectionsReorder,
                Permission::MediaAssetsViewAny,
                Permission::MediaAssetsView,
                Permission::MediaAssetsCreate,
                Permission::MediaAssetsUpdate,
                Permission::ContactMessagesViewAny,
                Permission::ContactMessagesView,
                Permission::ContactMessagesUpdate,
                Permission::ProjectsViewAny,
                Permission::ProjectsCreate,
                Permission::ProjectsUpdate,
                Permission::ServicesViewAny,
                Permission::ServicesCreate,
                Permission::ServicesUpdate,
            ],
            self::Viewer => [
                Permission::PanelAccess,
                Permission::CommentsViewAny,
                Permission::PagesViewAny,
                Permission::PagesView,
                Permission::PagesPreview,
                Permission::ArticlesViewAny,
                Permission::ArticlesView,
                Permission::ArticlesPreview,
                Permission::FaqsViewAny,
                Permission::FaqsView,
                Permission::TagsViewAny,
                Permission::TagsView,
                Permission::MenuItemsViewAny,
                Permission::MenuItemsView,
                Permission::HomeSectionsViewAny,
                Permission::HomeSectionsView,
                Permission::MediaAssetsViewAny,
                Permission::MediaAssetsView,
                Permission::ProjectsViewAny,
                Permission::ServicesViewAny,
            ],
        };
    }
}
