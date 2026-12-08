<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Tag;
use App\Models\User;

/**
 * Tags follow the articles they describe: admins and editors create and
 * rename them, a viewer lists and opens them read-only; only
 * administrators delete a tag, which removes it from every article.
 */
class TagPolicy
{
    /**
     * Determine whether the user can list tags in the panel.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::TagsViewAny);
    }

    /**
     * Determine whether the user can open the tag editor (read-only without
     * `update`).
     */
    public function view(User $user, Tag $tag): bool
    {
        return $user->hasPermission(Permission::TagsView);
    }

    /**
     * Determine whether the user can create tags.
     */
    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::TagsCreate);
    }

    /**
     * Determine whether the user can rename the tag.
     */
    public function update(User $user, Tag $tag): bool
    {
        return $user->hasPermission(Permission::TagsUpdate);
    }

    /**
     * Determine whether the user can delete the tag.
     */
    public function delete(User $user, Tag $tag): bool
    {
        return $user->hasPermission(Permission::TagsDelete);
    }

    /**
     * Determine whether the user can import tags from CSV (administrators;
     * an import writes many records at once).
     */
    public function import(User $user): bool
    {
        return $user->hasPermission(Permission::TagsImport);
    }
}
