<?php

namespace App\Exceptions;

use Exception;

/**
 * A change set already holds as many entries as it may keep; the step that
 * would add one more was not run.
 */
class ChangeSetFull extends Exception
{
    //
}
