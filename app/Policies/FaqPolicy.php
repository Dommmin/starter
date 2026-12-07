<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Faq;
use App\Models\User;

/**
 * Faqs are managed by admins and editors; a viewer lists and opens them
 * read-only. Only administrators may delete them.
 */
class FaqPolicy
{
    /**
     * Determine whether the user can list faqs in the panel.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::FaqsViewAny);
    }

    /**
     * Determine whether the user can open the faq editor (read-only without
     * `update`).
     */
    public function view(User $user, Faq $faq): bool
    {
        return $user->hasPermission(Permission::FaqsView);
    }

    /**
     * Determine whether the user can create faqs.
     */
    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::FaqsCreate);
    }

    /**
     * Determine whether the user can edit the faq.
     */
    public function update(User $user, Faq $faq): bool
    {
        return $user->hasPermission(Permission::FaqsUpdate);
    }

    /**
     * Determine whether the user can permanently delete the faq.
     */
    public function delete(User $user, Faq $faq): bool
    {
        return $user->hasPermission(Permission::FaqsDelete);
    }

    /**
     * Determine whether the user can import faqs from CSV (administrators;
     * an import writes many records at once).
     */
    public function import(User $user): bool
    {
        return $user->hasPermission(Permission::FaqsImport);
    }
}
