<?php

namespace App\Observers;

use App\Actions\Comments\EraseUserComments;
use App\Models\User;

/**
 * Both account deletion paths (panel and self-service) delete the model, so
 * the clean-up hangs on the model rather than on either of them.
 */
class UserCommentObserver
{
    public function __construct(private readonly EraseUserComments $erase) {}

    public function deleting(User $user): void
    {
        $this->erase->handle($user);
    }
}
