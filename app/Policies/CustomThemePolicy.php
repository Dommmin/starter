<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\CustomTheme;
use App\Models\User;

/**
 * Themes made in the panel belong to the site settings: whoever reads those
 * reads the themes, whoever changes them may change, add and delete themes.
 * Single colours and custom CSS also need the reserved `themes.advanced`.
 */
class CustomThemePolicy
{
    /**
     * Determine whether the user can list the themes.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::SiteSettingsView);
    }

    /**
     * Determine whether the user can open the theme.
     */
    public function view(User $user, CustomTheme $theme): bool
    {
        return $user->hasPermission(Permission::SiteSettingsView);
    }

    /**
     * Determine whether the user can create themes.
     */
    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::SiteSettingsUpdate);
    }

    /**
     * Determine whether the user can change the theme, or try one that has no
     * record yet.
     */
    public function update(User $user, CustomTheme $theme): bool
    {
        return $user->hasPermission(Permission::SiteSettingsUpdate);
    }

    /**
     * Determine whether the user can read and change overrides and custom CSS,
     * and save colours that are hard to read.
     */
    public function advanced(User $user): bool
    {
        return $user->hasPermission(Permission::SiteSettingsUpdate)
            && $user->hasPermission(Permission::ThemesAdvanced);
    }

    /**
     * Determine whether the user can delete the theme; one with overrides or
     * custom CSS only with `themes.advanced`. DeleteCustomTheme checks this
     * again and also refuses the active one.
     */
    public function delete(User $user, CustomTheme $theme): bool
    {
        return $user->hasPermission(Permission::SiteSettingsUpdate)
            && (! $theme->hasAdvancedSettings() || $user->hasPermission(Permission::ThemesAdvanced));
    }
}
