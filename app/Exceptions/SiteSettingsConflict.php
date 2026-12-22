<?php

namespace App\Exceptions;

use Exception;

/**
 * A site setting a proposal would change was changed by a person after the
 * proposal was made; nothing was written.
 */
class SiteSettingsConflict extends Exception
{
    /**
     * @param  list<string>  $fields  Keys whose live value differs from the one the proposal started from.
     */
    public function __construct(public readonly array $fields)
    {
        parent::__construct('Site settings changed in the meantime: '.implode(', ', $fields));
    }
}
