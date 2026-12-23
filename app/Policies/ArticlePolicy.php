<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Article;
use App\Models\User;
use App\Support\Content\PublishedContent;

/**
 * Articles are written and published by admins and editors; a viewer
 * lists, opens (read-only) and previews them. Copying (as a new draft)
 * follows the same rule as creating. Only administrators may
 * move an article to the trash, restore it or empty the trash.
 */
class ArticlePolicy
{
    /**
     * Determine whether the user can list articles in the panel.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::ArticlesViewAny);
    }

    /**
     * Determine whether the user can open the article editor (read-only
     * without `update`).
     */
    public function view(User $user, Article $article): bool
    {
        return $user->hasPermission(Permission::ArticlesView);
    }

    /**
     * Determine whether the user can create articles.
     */
    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::ArticlesCreate);
    }

    /**
     * Determine whether the user can edit the article and its translations.
     */
    public function update(User $user, Article $article): bool
    {
        return $user->hasPermission(Permission::ArticlesUpdate);
    }

    /**
     * Determine whether the user can change what the article shows: on a
     * draft with `update`, on a published or scheduled one with `publish` as
     * well.
     */
    public function updateContent(User $user, Article $article): bool
    {
        return $this->update($user, $article)
            && ($this->publish($user) || ! PublishedContent::has($article));
    }

    /**
     * Determine whether the user can copy the article as a new draft article.
     */
    public function duplicate(User $user, Article $article): bool
    {
        return $user->hasPermission(Permission::ArticlesCreate);
    }

    /**
     * Determine whether the user can preview saved, also unpublished,
     * translations of the article (same access as opening the editor).
     */
    public function preview(User $user, Article $article): bool
    {
        return $user->hasPermission(Permission::ArticlesPreview);
    }

    /**
     * Determine whether the user can make a translation visible to visitors.
     */
    public function publish(User $user): bool
    {
        return $user->hasPermission(Permission::ArticlesPublish);
    }

    /**
     * Determine whether the user can move the article to the trash.
     */
    public function delete(User $user, Article $article): bool
    {
        return $user->hasPermission(Permission::ArticlesDelete);
    }

    /**
     * Determine whether the user can see the articles in the trash.
     */
    public function viewTrashed(User $user): bool
    {
        return $user->hasPermission(Permission::ArticlesViewTrashed);
    }

    /**
     * Determine whether the user can bring the article back from the trash.
     */
    public function restore(User $user, Article $article): bool
    {
        return $user->hasPermission(Permission::ArticlesRestore);
    }

    /**
     * Determine whether the user can remove the article from the trash for good.
     */
    public function forceDelete(User $user, Article $article): bool
    {
        return $user->hasPermission(Permission::ArticlesForceDelete);
    }
}
