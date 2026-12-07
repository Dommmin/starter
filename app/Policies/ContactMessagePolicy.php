<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\ContactMessage;
use App\Models\User;

/**
 * Admins and editors read contact messages; a viewer does not (personal
 * data of senders). Only administrators trigger a new delivery, delete a
 * message or export the list.
 */
class ContactMessagePolicy
{
    /**
     * Determine whether the user can list contact messages.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::ContactMessagesViewAny);
    }

    /**
     * Determine whether the user can read the message.
     */
    public function view(User $user, ContactMessage $contactMessage): bool
    {
        return $user->hasPermission(Permission::ContactMessagesView);
    }

    /**
     * Determine whether the user can update lead status or internal notes.
     */
    public function update(User $user, ContactMessage $contactMessage): bool
    {
        return $user->hasPermission(Permission::ContactMessagesUpdate);
    }

    /**
     * Determine whether the user can queue another delivery attempt.
     */
    public function retry(User $user, ContactMessage $contactMessage): bool
    {
        return $user->hasPermission(Permission::ContactMessagesRetry);
    }

    /**
     * Determine whether the user can permanently delete the message.
     */
    public function delete(User $user, ContactMessage $contactMessage): bool
    {
        return $user->hasPermission(Permission::ContactMessagesDelete);
    }

    /**
     * Determine whether the user can export the filtered list as CSV.
     */
    public function export(User $user): bool
    {
        return $user->hasPermission(Permission::ContactMessagesExport);
    }
}
