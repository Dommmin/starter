<?php

namespace App\Actions\Comments;

use App\Actions\Notifications\NotifyPanel;
use App\Enums\CommentStatus;
use App\Enums\PanelNotificationKind;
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
    private const int MAILED_WAITING_COMMENTS = 3;

    public function __construct(
        private readonly LocalizedUrlGenerator $urls,
        private readonly NotifyPanel $panel,
    ) {}

    public function published(Comment $comment): void
    {
        // A trashed or unpublished article has no page to link to.
        $translation = $comment->article()->first()?->translations()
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
        // A waiting queue is already known: one account cannot flood the
        // moderators' inboxes.
        $waiting = Comment::query()
            ->where('user_id', $comment->user_id)
            ->where('status', CommentStatus::Pending)
            ->count();

        if ($waiting > self::MAILED_WAITING_COMMENTS) {
            return;
        }

        $title = $comment->article()->first()?->translations()
            ->where('locale', $comment->locale)
            ->value('title');

        $this->panel->handle(
            PanelNotificationKind::CommentPending,
            $comment->id,
            is_string($title) ? fn (): string => $title : null,
            $comment->user_id,
        );

        $moderators = User::permission(Permission::CommentsModerate->value)
            ->whereKeyNot($comment->user_id ?? 0)
            ->where('comment_notifications', true)
            ->get();

        Notification::send($moderators, new CommentAwaitingModeration($comment, route('admin.comments.index')));
    }
}
