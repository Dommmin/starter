<?php

namespace App\Actions\Comments;

use App\Enums\Permission;
use App\Models\Comment;
use App\Models\User;
use App\Notifications\CommentAwaitingModeration;
use App\Notifications\CommentMentioned;
use App\Notifications\CommentReplied;
use App\Services\Localization\LocalizedUrlGenerator;
use Illuminate\Support\Facades\Notification;

/**
 * Who hears about a comment. `published` is called once: when a comment is
 * created as approved or leaves the moderation queue.
 */
class NotifyAboutComment
{
    public function __construct(private readonly LocalizedUrlGenerator $urls) {}

    public function published(Comment $comment): void
    {
        $translation = $comment->article()->firstOrFail()->translations()
            ->published()
            ->where('locale', $comment->locale)
            ->first();

        if ($translation === null) {
            return;
        }

        $url = $this->urls->url('articles.show', ['slug' => $translation->slug], $comment->locale);
        $threadAuthorId = $comment->parent_id === null
            ? null
            : Comment::query()->whereKey($comment->parent_id)->value('user_id');

        $mentioned = $comment->mentions()->pluck('users.id')->all();
        $recipients = User::query()
            ->whereKey(array_filter([$threadAuthorId, ...$mentioned]))
            ->whereKeyNot($comment->user_id ?? 0)
            ->where('comment_notifications', true)
            ->get();

        foreach ($recipients as $recipient) {
            $recipient->notify($recipient->id === (int) $threadAuthorId
                ? new CommentReplied($comment, $url)
                : new CommentMentioned($comment, $url));
        }
    }

    public function pending(Comment $comment): void
    {
        $moderators = User::permission(Permission::CommentsModerate->value)
            ->whereKeyNot($comment->user_id ?? 0)
            ->where('comment_notifications', true)
            ->get();

        Notification::send($moderators, new CommentAwaitingModeration($comment, route('admin.comments.index')));
    }
}
