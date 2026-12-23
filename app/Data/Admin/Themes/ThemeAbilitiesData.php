<?php

namespace App\Data\Admin\Themes;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * UI hints only; every operation is authorized again on the backend. On the
 * create screen `update` says the form can be saved. `delete` is false for the
 * active theme, `copy` for one that no longer works.
 */
#[TypeScript]
class ThemeAbilitiesData extends Data
{
    public function __construct(
        public bool $update,
        public bool $delete,
        public bool $copy,
    ) {}
}
