<?php

namespace App\Actions\Comments;

use App\Models\Comment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Remove the text and authorship of every comment of an account that is being
 * deleted. Runs also when the module is turned off: the data is still there.
 */
class EraseUserComments
{
    public function __construct(private readonly DeleteComment $delete) {}

    public function handle(User $user): void
    {
        DB::transaction(function () use ($user): void {
            // Replies first, so an own thread does not leave a placeholder.
            Comment::query()
                ->where('user_id', $user->id)
                ->orderByDesc('id')
                ->get()
                ->each(fn (Comment $comment) => $this->delete->handle($comment));
        });
    }
}
