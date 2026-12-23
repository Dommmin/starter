<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\ContentBlock;
use App\Models\User;
use App\Support\Content\PublishedContent;

/**
 * Shared blocks belong to the pages that use them.
 */
class ContentBlockPolicy
{
    /**
     * Determine whether the user can change the content shown by every
     * section that follows the block.
     */
    public function updateContent(User $user, ContentBlock $block): bool
    {
        return $user->hasPermission(Permission::PagesUpdate)
            && ($user->hasPermission(Permission::PagesPublish) || ! PublishedContent::usesBlock($block));
    }

    /**
     * Determine whether the user can delete the block.
     */
    public function delete(User $user, ContentBlock $block): bool
    {
        return $this->updateContent($user, $block);
    }
}
