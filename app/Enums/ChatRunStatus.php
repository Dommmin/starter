<?php

namespace App\Enums;

/**
 * Closed set of the states of a chat message run.
 */
enum ChatRunStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Done = 'done';
    case Failed = 'failed';
}
