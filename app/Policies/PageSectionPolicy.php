<?php

namespace App\Policies;

use App\Models\ContentBlock;
use App\Models\Page;
use App\Models\PageSection;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Sections of a page follow the rights to the page: `update` on a draft, and
 * `publish` as well once the language of the section is published.
 */
class PageSectionPolicy
{
    /**
     * Determine whether the user can change the content of the section. The
     * content of a shared block shows on every page that uses it, so one
     * published page among them is enough to ask for `publish`.
     */
    public function update(User $user, PageSection $section, Page $page): Response
    {
        $arrange = $this->arrange($user, $section, $page);

        if ($arrange->denied() || $section->content_block_id === null) {
            return $arrange;
        }

        $block = ContentBlock::query()->find($section->content_block_id);

        return $block === null || $user->can('updateContent', $block) ? Response::allow() : Response::deny();
    }

    /**
     * Determine whether the user can show, hide, delete, share or detach the
     * section, which changes only its own page.
     */
    public function arrange(User $user, PageSection $section, Page $page): Response
    {
        if ($section->page_id !== $page->id) {
            return Response::denyAsNotFound();
        }

        return $user->can('updateContent', [$page, $section->locale]) ? Response::allow() : Response::deny();
    }
}
