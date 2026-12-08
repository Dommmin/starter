<?php

namespace App\Policies;

use App\Enums\CommentStatus;
use App\Enums\Module;
use App\Enums\Permission;
use App\Models\Comment;
use App\Models\User;

/**
 * Admins and editors moderate comments, a viewer only reads the list and the
 * author may delete their own. A disabled module denies everything.
 */
class CommentPolicy
{
    public function viewAny(User $user): bool
    {
        return Module::Comments->isEnabled() && $user->hasPermission(Permission::CommentsViewAny);
    }

    public function moderate(User $user, Comment $comment): bool
    {
        return Module::Comments->isEnabled() && $user->hasPermission(Permission::CommentsModerate);
    }

    public function delete(User $user, Comment $comment): bool
    {
        // A hidden comment keeps its author in the queue, so only a moderator
        // may remove it.
        $own = $comment->user_id === $user->id && $comment->status !== CommentStatus::Hidden;

        return Module::Comments->isEnabled()
            && ($own || $user->hasPermission(Permission::CommentsDelete));
    }
}
