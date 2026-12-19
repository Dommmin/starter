<?php

namespace App\Enums;

/**
 * What a change entry did to its record.
 */
enum ChangeOperation: string
{
    case Create = 'create';
    case Update = 'update';
}
