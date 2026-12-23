<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Why a user who manages roles may not change a particular one.
 */
#[TypeScript]
enum RoleReadOnlyReason: string
{
    case BuiltIn = 'built_in';
    case Own = 'own';
    case Broader = 'broader';

    /** An account of the role holds, directly, a permission the user lacks. */
    case StrongerAccount = 'stronger_account';
}
