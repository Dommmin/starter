<?php

namespace App\Notifications;

use App\Enums\CommentStatus;

class CommentAwaitingModeration extends CommentNotification
{
    protected function key(): string
    {
        return 'pending';
    }

    protected function expectedStatus(): CommentStatus
    {
        return CommentStatus::Pending;
    }
}
