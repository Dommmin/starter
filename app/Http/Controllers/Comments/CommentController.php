<?php

namespace App\Http\Controllers\Comments;

use App\Actions\Comments\DeleteComment;
use App\Actions\Comments\ModerateComment;
use App\Actions\Comments\PostComment;
use App\Enums\CommentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Comments\StoreCommentRequest;
use App\Models\Comment;
use App\Models\User;
use App\Repositories\Comments\CommentRepository;
use App\Repositories\Content\ArticleRepository;
use App\Services\Localization\LocalizationManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Route parameters are read from the request: the same actions serve the
 * default locale and the `{locale}` prefixed routes.
 */
class CommentController extends Controller
{
    public function store(
        StoreCommentRequest $request,
        ArticleRepository $articles,
        CommentRepository $comments,
        LocalizationManager $localization,
        PostComment $post,
    ): RedirectResponse {
        $locale = $localization->getCurrentLocale($request);
        $translation = $articles->findPublishedTranslation($locale, (string) $request->route('slug'));

        abort_if($translation === null, 404);

        $article = $translation->article;

        abort_unless($article->comments_enabled, 403);

        /** @var User $user */
        $user = $request->user();

        // A filled honeypot or a rejected Turnstile token gets the same answer as a queued comment.
        if (filled($request->input('website')) || ! $request->turnstilePassed()) {
            return $this->answer(CommentStatus::Pending);
        }

        $parent = null;

        if ($request->validated('parent_id') !== null) {
            $parent = $comments->findReplyTarget($article, $locale, (int) $request->validated('parent_id'));

            if ($parent === null) {
                throw ValidationException::withMessages(['parent_id' => __('public.comments.parentGone')]);
            }
        }

        $comment = $post->handle($article, $locale, $user, $request->string('body')->toString(), $parent, $request->mentionIds());

        return $this->answer($comment->status);
    }

    public function destroy(Request $request, DeleteComment $delete, ModerateComment $moderate): RedirectResponse
    {
        $comment = Comment::query()->findOrFail((int) $request->route('comment'));

        Gate::authorize('delete', $comment);

        /** @var User $actor */
        $actor = $request->user();

        // Removing somebody else's words is a moderator decision and is audited.
        $comment->user_id === $actor->id ? $delete->handle($comment) : $moderate->delete($comment, $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('public.comments.deletedToast')]);

        return back();
    }

    private function answer(CommentStatus $status): RedirectResponse
    {
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __($status === CommentStatus::Approved ? 'public.comments.postedToast' : 'public.comments.pendingToast'),
        ]);

        return back();
    }
}
