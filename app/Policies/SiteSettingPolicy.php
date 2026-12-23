<?php

namespace App\Policies;

use App\Actions\Content\BuildContentExport;
use App\Enums\Permission;
use App\Models\User;

/**
 * Site settings (brand, contact details, SEO defaults, contact form
 * recipient) are managed by administrators only. The abilities are checked
 * against the class because the singleton row may not exist yet.
 */
class SiteSettingPolicy
{
    public function __construct(private readonly BuildContentExport $export) {}

    /**
     * Determine whether the user can open the site settings form.
     */
    public function view(User $user): bool
    {
        return $user->hasPermission(Permission::SiteSettingsView);
    }

    /**
     * Determine whether the user can change the site settings.
     */
    public function update(User $user): bool
    {
        return $user->hasPermission(Permission::SiteSettingsUpdate);
    }

    /**
     * Determine whether the user can download the content of the whole site:
     * the archive shows every section it holds.
     */
    public function exportContent(User $user): bool
    {
        return $this->update($user) && array_all(
            $this->export->requiredPermissions(),
            fn (Permission $permission): bool => $user->hasPermission($permission),
        );
    }
}
