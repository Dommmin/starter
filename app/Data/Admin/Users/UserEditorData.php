<?php

namespace App\Data\Admin\Users;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Props of the `admin/users/create` and `admin/users/edit` screens.
 * `roles` holds only the roles the signed-in account may assign.
 */
#[TypeScript]
class UserEditorData extends Data
{
    public function __construct(
        public UserFormData $user,
        public UserAbilitiesData $can,
        /** @var list<RoleOptionData> */
        public array $roles,
    ) {}
}
