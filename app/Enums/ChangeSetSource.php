<?php

namespace App\Enums;

/**
 * Who made the changes of a set: the assistant, or a person undoing another
 * set.
 */
enum ChangeSetSource: string
{
    case Assistant = 'assistant';
    case Undo = 'undo';
}
