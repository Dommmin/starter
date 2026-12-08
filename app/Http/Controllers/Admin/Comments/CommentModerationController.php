<?php

namespace App\Http\Controllers\Admin\Comments;

use App\Actions\Comments\ModerateComment;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Comments\ListCommentsRequest;
use App\Models\Comment;
use App\Models\User;
use App\Services\Localization\LocalizedUrlGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Moderation list. Every route checks CommentPolicy through `can`.
 */
class CommentModerationController extends Controller
{
    public function index(ListCommentsRequest $request, LocalizedUrlGenerator $urls): Response
    {
        $listQuery = $request->listQuery();
        $validated = $request->validated();

        $paginator = $listQuery->paginate(
            // Emptied placeholders have nothing left to moderate; comments of a
            // trashed article come back when it is restored.
            Comment::query()->whereNull('deleted_at')->whereHas('article')->with(['author', 'article.translations']),
            $validated,
        );

        /** @var User $actor */
        $actor = $request->user();

        return Inertia::render('admin/comments/index', [
            ...$listQuery->payload($paginator, function (Comment $comment) use ($urls): array {
                $translation = $comment->article->translation($comment->locale);

                return [
                    'id' => $comment->id,
                    'body' => (string) $comment->body,
                    'authorName' => $comment->author?->name,
                    'articleTitle' => $translation?->title,
                    'articleUrl' => $translation?->isPublished()
                        ? $urls->url('articles.show', ['slug' => $translation->slug], $comment->locale)
                        : null,
                    'locale' => $comment->locale,
                    'status' => $comment->status->value,
                    'isReply' => $comment->parent_id !== null,
                    'createdAt' => $comment->created_at?->toIso8601String(),
                ];
            }, $validated),
            'can' => [
                'moderate' => $actor->hasPermission(Permission::CommentsModerate),
                'delete' => $actor->hasPermission(Permission::CommentsDelete),
            ],
        ]);
    }

    public function approve(Request $request, Comment $comment, ModerateComment $moderate): RedirectResponse
    {
        $moderate->approve($comment, $request->user());

        return $this->done('approved');
    }

    public function hide(Request $request, Comment $comment, ModerateComment $moderate): RedirectResponse
    {
        $moderate->hide($comment, $request->user());

        return $this->done('hidden');
    }

    public function destroy(Request $request, Comment $comment, ModerateComment $moderate): RedirectResponse
    {
        $moderate->delete($comment, $request->user());

        return $this->done('deleted');
    }

    private function done(string $key): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __("admin.comments.toast.{$key}")]);

        return back();
    }
}
