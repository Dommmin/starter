<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Page;
use App\Models\User;
use App\Support\Content\PublishedContent;

/**
 * Content pages are edited and published by admins and editors; a viewer
 * lists, opens (read-only) and previews them. Copying (as a new draft)
 * follows the same rule as creating. Only administrators may
 * move a page to the trash, restore it or empty the trash.
 */
class PagePolicy
{
    /**
     * Determine whether the user can list pages in the panel.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::PagesViewAny);
    }

    /**
     * Determine whether the user can open the page editor (read-only
     * without `update`).
     */
    public function view(User $user, Page $page): bool
    {
        return $user->hasPermission(Permission::PagesView);
    }

    /**
     * Determine whether the user can create pages.
     */
    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::PagesCreate);
    }

    /**
     * Determine whether the user can edit the page and its translations.
     */
    public function update(User $user, Page $page): bool
    {
        return $user->hasPermission(Permission::PagesUpdate);
    }

    /**
     * Determine whether the user can change what the page shows: on a draft
     * with `update`, on a published page with `publish` as well. Sections
     * belong to one language, so only its translation counts for them.
     */
    public function updateContent(User $user, Page $page, ?string $locale = null): bool
    {
        return $this->update($user, $page)
            && ($this->publish($user) || ! PublishedContent::has($page, $locale));
    }

    /**
     * Determine whether the user can copy the page as a new draft page.
     */
    public function duplicate(User $user, Page $page): bool
    {
        return $user->hasPermission(Permission::PagesCreate);
    }

    /**
     * Determine whether the user can preview saved, also unpublished,
     * translations of the page (same access as opening the editor).
     */
    public function preview(User $user, Page $page): bool
    {
        return $user->hasPermission(Permission::PagesPreview);
    }

    /**
     * Determine whether the user can make a translation visible to visitors.
     */
    public function publish(User $user): bool
    {
        return $user->hasPermission(Permission::PagesPublish);
    }

    /**
     * Determine whether the user can move the page to the trash.
     */
    public function delete(User $user, Page $page): bool
    {
        return $user->hasPermission(Permission::PagesDelete);
    }

    /**
     * Determine whether the user can see the pages in the trash.
     */
    public function viewTrashed(User $user): bool
    {
        return $user->hasPermission(Permission::PagesViewTrashed);
    }

    /**
     * Determine whether the user can bring the page back from the trash.
     */
    public function restore(User $user, Page $page): bool
    {
        return $user->hasPermission(Permission::PagesRestore);
    }

    /**
     * Determine whether the user can remove the page from the trash for good.
     */
    public function forceDelete(User $user, Page $page): bool
    {
        return $user->hasPermission(Permission::PagesForceDelete);
    }
}
