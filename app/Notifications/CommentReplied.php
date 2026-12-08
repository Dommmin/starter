<?php

namespace App\Notifications;

class CommentReplied extends CommentNotification
{
    protected function key(): string
    {
        return 'replied';
    }
}
