<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\MenuItem;
use App\Models\User;

/**
 * Navigation menus are managed by admins and editors, including deletion
 * (human decision for the navigation-menu scope); a viewer sees the menus
 * and opens items read-only.
 */
class MenuItemPolicy
{
    /**
     * Determine whether the user can see the menus in the panel.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::MenuItemsViewAny);
    }

    /**
     * Determine whether the user can open the menu item editor (read-only
     * without `update`).
     */
    public function view(User $user, MenuItem $menuItem): bool
    {
        return $user->hasPermission(Permission::MenuItemsView);
    }

    /**
     * Determine whether the user can add menu items.
     */
    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::MenuItemsCreate);
    }

    /**
     * Determine whether the user can edit the menu item.
     */
    public function update(User $user, MenuItem $menuItem): bool
    {
        return $user->hasPermission(Permission::MenuItemsUpdate);
    }

    /**
     * Determine whether the user can change the order of menu items.
     */
    public function reorder(User $user): bool
    {
        return $user->hasPermission(Permission::MenuItemsReorder);
    }

    /**
     * Determine whether the user can delete the menu item with its children.
     */
    public function delete(User $user, MenuItem $menuItem): bool
    {
        return $user->hasPermission(Permission::MenuItemsDelete);
    }
}
