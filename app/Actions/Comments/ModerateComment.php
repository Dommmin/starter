<?php

namespace App\Actions\Comments;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Enums\CommentStatus;
use App\Models\Comment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Moderator decisions. Audit entries record the state change, never the text.
 * Only leaving the queue notifies readers: restoring a hidden comment does
 * not mail again.
 */
class ModerateComment
{
    public function __construct(
        private readonly RecordAuditEvent $audit,
        private readonly NotifyAboutComment $notify,
        private readonly DeleteComment $delete,
    ) {}

    public function approve(Comment $comment, User $actor): void
    {
        $this->change($comment, $actor, CommentStatus::Approved, AuditAction::CommentApproved);
    }

    public function hide(Comment $comment, User $actor): void
    {
        $this->change($comment, $actor, CommentStatus::Hidden, AuditAction::CommentHidden);
    }

    public function delete(Comment $comment, User $actor): void
    {
        DB::transaction(function () use ($comment, $actor): void {
            $this->audit->handle(AuditAction::CommentDeleted, $comment, $actor);
            $this->delete->handle($comment);
        });
    }

    private function change(Comment $comment, User $actor, CommentStatus $status, AuditAction $action): void
    {
        DB::transaction(function () use ($comment, $actor, $status, $action): void {
            $locked = Comment::query()->whereKey($comment->id)->lockForUpdate()->firstOrFail();
            $former = $locked->status;

            if ($former === $status || $locked->deleted_at !== null) {
                return;
            }

            $locked->update(['status' => $status]);

            $this->audit->handle($action, $locked, $actor, [
                'status' => RecordAuditEvent::change($former->value, $status->value),
            ]);

            if ($former === CommentStatus::Pending && $status === CommentStatus::Approved) {
                $this->notify->published($locked);
            }
        });
    }
}
