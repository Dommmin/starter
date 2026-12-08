<?php

namespace App\Actions\Comments;

use App\Models\Comment;
use Illuminate\Support\Facades\DB;

/**
 * Irreversible removal. A comment with replies stays as an empty placeholder
 * so the thread keeps its shape; the placeholder goes with its last reply.
 */
class DeleteComment
{
    public function handle(Comment $comment): void
    {
        DB::transaction(function () use ($comment): void {
            $locked = Comment::query()->whereKey($comment->id)->lockForUpdate()->first();

            if ($locked === null) {
                return;
            }

            if ($locked->replies()->exists()) {
                $locked->mentions()->detach();
                $locked->forceFill(['body' => null, 'user_id' => null, 'deleted_at' => $locked->deleted_at ?? now()])->save();

                return;
            }

            $parentId = $locked->parent_id;
            $locked->delete();

            if ($parentId === null) {
                return;
            }

            // Two statements: MySQL refuses a delete whose subquery reads the
            // same table.
            $parent = Comment::query()->whereKey($parentId)->whereNotNull('deleted_at')->lockForUpdate()->first();

            if ($parent !== null && ! $parent->replies()->exists()) {
                $parent->delete();
            }
        });
    }
}
