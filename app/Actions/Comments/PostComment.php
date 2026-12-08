<?php

namespace App\Actions\Comments;

use App\Enums\CommentStatus;
use App\Enums\Permission;
use App\Models\Article;
use App\Models\Comment;
use App\Models\User;
use App\Repositories\Comments\CommentRepository;
use Illuminate\Support\Facades\DB;

class PostComment
{
    public function __construct(
        private readonly CommentRepository $comments,
        private readonly NotifyAboutComment $notify,
    ) {}

    /**
     * Store a comment, or return the identical one sent a moment ago. A reply
     * to a reply joins the root thread; mentions of accounts outside the
     * discussion are ignored.
     *
     * @param  list<int>  $mentionIds
     */
    public function handle(Article $article, string $locale, User $user, string $body, ?Comment $parent, array $mentionIds): Comment
    {
        $threadId = $parent === null ? null : ($parent->parent_id ?? $parent->id);

        return DB::transaction(function () use ($article, $locale, $user, $body, $parent, $threadId, $mentionIds): Comment {
            // Serialises double submits of one account.
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            $duplicate = $this->comments->findRecentDuplicate($article, $locale, $user, $body, $threadId);

            if ($duplicate !== null) {
                return $duplicate;
            }

            $publishes = $user->hasPermission(Permission::CommentsModerate) || $this->comments->isTrusted($user);

            // The thread has one level, so the answered reply is named instead.
            if ($parent?->parent_id !== null && $parent->user_id !== null) {
                $mentionIds[] = $parent->user_id;
            }

            $mentions = array_values(array_diff(
                array_intersect(array_unique($mentionIds), $this->comments->participantIds($article, $locale)),
                [$user->id],
            ));

            $comment = Comment::query()->create([
                'article_id' => $article->id,
                'locale' => $locale,
                'user_id' => $user->id,
                'parent_id' => $threadId,
                'body' => $body,
                'status' => $publishes ? CommentStatus::Approved : CommentStatus::Pending,
            ]);

            $comment->mentions()->sync($mentions);

            $publishes ? $this->notify->published($comment) : $this->notify->pending($comment);

            return $comment;
        });
    }
}
