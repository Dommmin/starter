<?php

namespace App\Exceptions;

use App\Data\Admin\Themes\ContrastFailureData;
use Illuminate\Validation\ValidationException;

/**
 * A theme was not saved because texts or field borders would be hard to see.
 * A validation error on `contrast` that also carries the pairs.
 */
class UnreadableTheme extends ValidationException
{
    /** @var list<ContrastFailureData> */
    public array $failures = [];

    /**
     * @param  list<ContrastFailureData>  $failures
     */
    public static function because(array $failures): self
    {
        $exception = self::withMessages(['contrast' => __('admin.themes.unreadable')]);
        $exception->failures = $failures;

        return $exception;
    }
}
