<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\ArticleSeries;
use App\Models\User;

/**
 * Series follow the articles they group and use the article permissions.
 */
class ArticleSeriesPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::ArticlesViewAny);
    }

    public function view(User $user, ArticleSeries $series): bool
    {
        return $user->hasPermission(Permission::ArticlesView);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::ArticlesCreate);
    }

    public function update(User $user, ArticleSeries $series): bool
    {
        return $user->hasPermission(Permission::ArticlesUpdate);
    }

    public function delete(User $user, ArticleSeries $series): bool
    {
        return $user->hasPermission(Permission::ArticlesDelete);
    }
}
