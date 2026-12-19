<?php

namespace App\Exceptions;

use Exception;

/**
 * The change set is no longer open: it was published or discarded, and no
 * step may add an entry to it any more.
 */
class ChangeSetClosed extends Exception
{
    //
}
