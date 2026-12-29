<?php

namespace App\Enums;

/**
 * Result of one CSV row of the redirect coverage audit; the first
 * difference found decides, in the order of the cases below.
 */
enum RedirectCoverageResult: string
{
    case Missing = 'missing';
    case ActivityMismatch = 'activity_mismatch';
    case StatusMismatch = 'status_mismatch';
    case TargetMismatch = 'target_mismatch';
    case Ok = 'ok';
}
