<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\HomeSection;
use App\Models\User;

/**
 * Home page sections are managed by admins and editors; a viewer lists
 * them and opens a section read-only. Sections are never created or
 * deleted in the panel (one per type and locale, see EnsureHomeSections),
 * so there are no such abilities.
 */
class HomeSectionPolicy
{
    /**
     * Determine whether the user can list the sections in the panel.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::HomeSectionsViewAny);
    }

    /**
     * Determine whether the user can open the section editor (read-only
     * without `update`).
     */
    public function view(User $user, HomeSection $homeSection): bool
    {
        return $user->hasPermission(Permission::HomeSectionsView);
    }

    /**
     * Determine whether the user can edit or toggle the section.
     */
    public function update(User $user, HomeSection $homeSection): bool
    {
        return $user->hasPermission(Permission::HomeSectionsUpdate);
    }

    /**
     * Determine whether the user can change the order of the sections.
     */
    public function reorder(User $user): bool
    {
        return $user->hasPermission(Permission::HomeSectionsReorder);
    }
}
