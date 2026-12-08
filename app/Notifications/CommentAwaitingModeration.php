<?php

namespace App\Notifications;

class CommentAwaitingModeration extends CommentNotification
{
    protected function key(): string
    {
        return 'pending';
    }
}
