<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\ContactForm;
use App\Models\User;

/**
 * Only administrators configure contact forms (they decide which personal
 * data the site collects). The default form cannot be deleted: sections
 * and submissions fall back to it.
 */
class ContactFormPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::ContactFormsViewAny);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::ContactFormsCreate);
    }

    public function update(User $user, ContactForm $contactForm): bool
    {
        return $user->hasPermission(Permission::ContactFormsUpdate);
    }

    public function delete(User $user, ContactForm $contactForm): bool
    {
        return $user->hasPermission(Permission::ContactFormsDelete)
            && $contactForm->key !== ContactForm::DEFAULT_KEY;
    }
}
