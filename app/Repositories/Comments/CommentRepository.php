<?php

namespace App\Repositories\Comments;

use App\Enums\CommentStatus;
use App\Models\Article;
use App\Models\Comment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;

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
        $ids = Comment::query()
            ->where('article_id', $article->id)
            ->where('locale', $locale)
            ->where('status', CommentStatus::Approved)
            ->whereNull('deleted_at')
            ->whereNotNull('user_id')
            ->distinct()
            ->pluck('user_id')
            ->all();

        return array_values(array_map(intval(...), $ids));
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
     * Root comments with the replies the viewer may see. Visible comments and
     * the viewer's own pending ones; a hidden or deleted root only while it
     * still holds a visible reply.
     *
     * @return Collection<int, Comment>
     */
    public function threads(Article $article, string $locale, ?User $viewer, int $limit): Collection
    {
        return $this->roots($article, $locale, $viewer)->limit($limit)->get();
    }

    /**
     * The viewer's own threads that are waiting or just written: threads run
     * from the oldest, so a new one would otherwise fall outside the batch.
     *
     * @param  array<int, int>  $exceptIds
     * @return Collection<int, Comment>
     */
    public function ownNewThreads(Article $article, string $locale, User $viewer, array $exceptIds): Collection
    {
        return $this->roots($article, $locale, $viewer)
            ->whereKeyNot($exceptIds)
            ->where('user_id', $viewer->id)
            ->where(fn (Builder $query) => $query
                ->where('status', CommentStatus::Pending)
                ->orWhere('created_at', '>=', now()->subMinutes(5)))
            ->limit(20)
            ->get();
    }

    /**
     * @return Builder<Comment>
     */
    private function roots(Article $article, string $locale, ?User $viewer): Builder
    {
        $visible = function (Builder|Relation $query) use ($viewer): void {
            $query->where(function (Builder $query) use ($viewer): void {
                $query->where(fn (Builder $query) => $query
                    ->where('status', CommentStatus::Approved)
                    ->whereNull('deleted_at'));

                if ($viewer !== null) {
                    $query->orWhere(fn (Builder $query) => $query
                        ->where('status', CommentStatus::Pending)
                        ->where('user_id', $viewer->id));
                }
            });
        };

        return Comment::query()
            ->where('article_id', $article->id)
            ->where('locale', $locale)
            ->whereNull('parent_id')
            ->where(function (Builder $query) use ($visible): void {
                $query->where($visible)->orWhere(fn (Builder $query) => $query
                    ->where(fn (Builder $query) => $query
                        ->where('status', CommentStatus::Hidden)
                        ->orWhereNotNull('deleted_at'))
                    ->whereHas('replies', $visible));
            })
            ->with(['author', 'replies' => $visible, 'replies.author'])
            ->orderBy('id');
    }

    public function countVisible(Article $article, string $locale): int
    {
        return Comment::query()
            ->where('article_id', $article->id)
            ->where('locale', $locale)
            ->where('status', CommentStatus::Approved)
            ->whereNull('deleted_at')
            ->count();
    }

    /**
     * Names to suggest after `@`, without the asking account. Never addresses.
     *
     * @return list<array{id: int, name: string}>
     */
    public function participants(Article $article, string $locale, int $exceptUserId): array
    {
        $users = User::query()
            ->whereIn('id', $this->participantIds($article, $locale))
            ->whereKeyNot($exceptUserId)
            ->orderBy('name')
            ->limit(100)
            ->get(['id', 'name'])
            ->all();

        return array_values(array_map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name], $users));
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

    public function findRecentDuplicate(Article $article, string $locale, User $user, string $body, ?int $threadId): ?Comment
    {
        return Comment::query()
            ->where('article_id', $article->id)
            ->where('locale', $locale)
            ->where('parent_id', $threadId)
            ->where('user_id', $user->id)
            ->where('body', $body)
            ->where('created_at', '>=', now()->subMinute())
            ->first();
    }
}
