<?php

namespace App\Http\Controllers\Reactions;

use App\Actions\Reactions\SetReaction;
use App\Enums\CommentStatus;
use App\Enums\Module;
use App\Enums\ReactionTarget;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reactions\SetReactionRequest;
use App\Models\Comment;
use App\Models\User;
use App\Repositories\Content\ArticleRepository;
use App\Services\Localization\LocalizationManager;
use Illuminate\Http\RedirectResponse;

/**
 * Only what the public can see can be voted on; anything else is a 404.
 */
class ReactionController extends Controller
{
    public function article(
        SetReactionRequest $request,
        ArticleRepository $articles,
        LocalizationManager $localization,
        SetReaction $set,
    ): RedirectResponse {
        $translation = $articles->findPublishedTranslation(
            $localization->getCurrentLocale($request),
            (string) $request->route('slug'),
        );

        abort_if($translation === null, 404);

        return $this->vote($request, $set, ReactionTarget::Article, $translation->article_id);
    }

    public function comment(SetReactionRequest $request, ArticleRepository $articles, SetReaction $set): RedirectResponse
    {
        abort_unless(Module::Comments->isEnabled(), 404);

        $comment = Comment::query()
            ->where('status', CommentStatus::Approved)
            ->whereNull('deleted_at')
            ->find((int) $request->route('comment'));

        abort_if($comment === null || ! $articles->isPublished($comment->article_id, $comment->locale), 404);

        return $this->vote($request, $set, ReactionTarget::Comment, $comment->id);
    }

    private function vote(SetReactionRequest $request, SetReaction $set, ReactionTarget $target, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $set->handle($user, $target, $id, $request->integer('value'));

        return back();
    }
}
