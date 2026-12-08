<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\ArticleCta;
use App\Models\User;

/**
 * Call to action boxes are part of the articles and use their permissions.
 */
class ArticleCtaPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::ArticlesViewAny);
    }

    public function view(User $user, ArticleCta $cta): bool
    {
        return $user->hasPermission(Permission::ArticlesView);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::ArticlesCreate);
    }

    public function update(User $user, ArticleCta $cta): bool
    {
        return $user->hasPermission(Permission::ArticlesUpdate);
    }

    public function delete(User $user, ArticleCta $cta): bool
    {
        return $user->hasPermission(Permission::ArticlesDelete);
    }
}
