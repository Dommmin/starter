<?php

namespace App\Policies;

use App\Enums\Module;
use App\Enums\Permission;
use App\Models\NewsletterSubscriber;
use App\Models\User;

/**
 * The list holds addresses of readers, so only administrators have these
 * permissions. A disabled module denies everything.
 */
class NewsletterSubscriberPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::NewsletterViewAny);
    }

    public function delete(User $user, NewsletterSubscriber $subscriber): bool
    {
        return $this->allows($user, Permission::NewsletterDelete);
    }

    public function export(User $user): bool
    {
        return $this->allows($user, Permission::NewsletterExport);
    }

    public function updateSettings(User $user): bool
    {
        return $this->allows($user, Permission::NewsletterUpdate);
    }

    public function send(User $user): bool
    {
        return $this->allows($user, Permission::NewsletterSend);
    }

    private function allows(User $user, Permission $permission): bool
    {
        return Module::Newsletter->isEnabled() && $user->hasPermission($permission);
    }
}
