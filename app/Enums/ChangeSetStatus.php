<?php

namespace App\Enums;

/**
 * Publication state of a change set.
 */
enum ChangeSetStatus: string
{
    case Open = 'open';
    case Published = 'published';
    case Discarded = 'discarded';
}
