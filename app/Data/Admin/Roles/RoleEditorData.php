<?php

namespace App\Data\Admin\Roles;

use App\Enums\RoleReadOnlyReason;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Props of the `admin/roles/create` and `admin/roles/edit` screens.
 */
#[TypeScript]
class RoleEditorData extends Data
{
    /**
     * @param  list<PermissionSectionData>  $sections
     * @param  list<string>  $grantable  Permission names the actor can grant.
     * @param  list<RoleTemplateData>  $templates
     * @param  RoleReadOnlyReason|null  $readOnlyReason  Null when the role can be saved.
     */
    public function __construct(
        public ?RoleFormData $role,
        public array $sections,
        public array $grantable,
        public array $templates,
        public RoleAbilitiesData $can,
        public ?RoleReadOnlyReason $readOnlyReason,
    ) {}
}
