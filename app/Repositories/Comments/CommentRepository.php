<?php

namespace App\Repositories\Comments;

use App\Enums\CommentStatus;
use App\Models\Article;
use App\Models\Comment;
use App\Models\User;

class CommentRepository
{
    /**
     * Authors of the visible comments in one discussion: the only accounts
     * that may be mentioned, so the module never lists other users.
     *
     * @return list<int>
     */
    public function participantIds(Article $article, string $locale): array
    {
        return Comment::query()
            ->where('article_id', $article->id)
            ->where('locale', $locale)
            ->where('status', CommentStatus::Approved)
            ->whereNull('deleted_at')
            ->whereNotNull('user_id')
            ->distinct()
            ->pluck('user_id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    /**
     * An account publishes without moderation once it has an approved comment
     * and none that a moderator keeps hidden.
     */
    public function isTrusted(User $user): bool
    {
        $comments = Comment::query()->where('user_id', $user->id);

        return (clone $comments)->where('status', CommentStatus::Approved)->exists()
            && ! (clone $comments)->where('status', CommentStatus::Hidden)->exists();
    }

    /**
     * The comment a reader may answer: visible, in this discussion.
     */
    public function findReplyTarget(Article $article, string $locale, int $id): ?Comment
    {
        return Comment::query()
            ->whereKey($id)
            ->where('article_id', $article->id)
            ->where('locale', $locale)
            ->where('status', CommentStatus::Approved)
            ->whereNull('deleted_at')
            ->first();
    }

    public function findRecentDuplicate(Article $article, string $locale, User $user, string $body): ?Comment
    {
        return Comment::query()
            ->where('article_id', $article->id)
            ->where('locale', $locale)
            ->where('user_id', $user->id)
            ->where('body', $body)
            ->where('created_at', '>=', now()->subMinute())
            ->first();
    }
}
