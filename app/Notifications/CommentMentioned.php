<?php

namespace App\Notifications;

class CommentMentioned extends CommentNotification
{
    protected function key(): string
    {
        return 'mentioned';
    }
}
