<?php

namespace App\Policies;

use App\Enums\Module;
use App\Enums\Permission;
use App\Models\LeadMagnet;
use App\Models\User;

/**
 * Materials are part of the newsletter: reading them takes the right to see
 * the subscribers, adding and changing them the right to change the
 * newsletter settings, deleting one `newsletter.delete`. A disabled
 * newsletter module denies everything.
 */
class LeadMagnetPolicy
{
    public function __construct(private readonly NewsletterSubscriberPolicy $newsletter) {}

    public function viewAny(User $user): bool
    {
        return $this->newsletter->viewAny($user);
    }

    public function view(User $user, LeadMagnet $leadMagnet): bool
    {
        return $this->newsletter->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->newsletter->updateSettings($user);
    }

    public function update(User $user, LeadMagnet $leadMagnet): bool
    {
        return $this->newsletter->updateSettings($user);
    }

    public function delete(User $user, LeadMagnet $leadMagnet): bool
    {
        return Module::Newsletter->isEnabled() && $user->hasPermission(Permission::NewsletterDelete);
    }
}
