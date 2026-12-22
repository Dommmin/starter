<?php

namespace App\Http\Controllers\Admin\Roles;

use App\Actions\Audit\ShareRecordHistory;
use App\Actions\Roles\DeleteRole;
use App\Actions\Roles\SaveRole;
use App\Data\Admin\Roles\RoleAbilitiesData;
use App\Data\Admin\Roles\RoleEditorData;
use App\Data\Admin\Roles\RoleFormData;
use App\Data\Admin\Roles\RoleIndexAbilitiesData;
use App\Data\Admin\Roles\RoleIndexData;
use App\Data\Admin\Roles\RoleRowData;
use App\Data\Admin\Roles\RoleTemplateData;
use App\Enums\RoleReadOnlyReason;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Roles\SaveRoleRequest;
use App\Models\User;
use App\Policies\RolePolicy;
use App\Repositories\Roles\RoleRepository;
use App\Support\Permissions\GrantGuard;
use App\Support\Permissions\PermissionCatalog;
use App\Support\Permissions\RoleLabel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

/**
 * Panel roles. Authorization: `can` middleware on every route (RolePolicy);
 * mutations also require a recently confirmed password. The actions enforce
 * the rules again under their lock.
 */
class RoleController extends Controller
{
    public function __construct(
        private readonly RoleRepository $roles,
        private readonly PermissionCatalog $catalog,
        private readonly GrantGuard $grantGuard,
    ) {}

    /**
     * List the roles with their usage.
     */
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        return Inertia::render('admin/roles/index', new RoleIndexData(
            items: array_values($this->roles->all()->map(fn (Role $role): RoleRowData => new RoleRowData(
                id: (int) $role->getKey(),
                name: $role->name,
                label: $this->label($role),
                builtIn: UserRole::tryFrom($role->name) !== null,
                usersCount: (int) $role->getAttribute('users_count'),
                can: $this->abilities($actor, $role),
            ))->all()),
            can: new RoleIndexAbilitiesData(create: $actor->can('create', Role::class)),
        ));
    }

    /**
     * Show the form for a new role.
     */
    public function create(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        return $this->editor('admin/roles/create', $actor, null, new RoleAbilitiesData(update: true, delete: false, copy: false));
    }

    /**
     * Store a new role.
     */
    public function store(SaveRoleRequest $request, SaveRole $saveRole): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $role = $saveRole->handle($actor, null, $request->string('name')->toString(), $request->permissions());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.roles.created')]);

        return to_route('admin.roles.edit', $role->getKey());
    }

    /**
     * Show the role; read-only when the actor may not change it.
     */
    public function edit(Request $request, Role $role, ShareRecordHistory $recordHistory, RolePolicy $policy): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        $recordHistory->handle($actor, $role);

        return $this->editor(
            'admin/roles/edit',
            $actor,
            RoleFormData::fromRole($role, $this->catalog),
            $this->abilities($actor, $role),
            $policy->readOnlyReason($actor, $role),
        );
    }

    /**
     * Update the role; a stale `version` yields a `conflict` error.
     */
    public function update(SaveRoleRequest $request, Role $role, SaveRole $saveRole): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $saveRole->handle($actor, $role, $request->string('name')->toString(), $request->permissions(), $request->expectedVersion());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.roles.updated')]);

        return to_route('admin.roles.edit', $role->getKey());
    }

    /**
     * Delete a role no account uses.
     */
    public function destroy(Request $request, Role $role, DeleteRole $deleteRole): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $deleteRole->handle($actor, $role);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.roles.deleted')]);

        return to_route('admin.roles.index');
    }

    private function editor(string $page, User $actor, ?RoleFormData $role, RoleAbilitiesData $can, ?RoleReadOnlyReason $readOnlyReason = null): Response
    {
        $templates = [];

        foreach ($this->roles->all() as $template) {
            if ($this->canCopy($actor, $template)) {
                $templates[] = new RoleTemplateData((string) $template->getKey(), $this->label($template), $this->catalog->of($template));
            }
        }

        // Saving a permission brings its view permissions, which count too.
        $grantable = array_values(array_filter(
            $this->catalog->names(),
            fn (string $name): bool => $this->grantGuard->covers($actor, $this->catalog->normalize([$name])),
        ));
        sort($grantable);

        return Inertia::render($page, new RoleEditorData(
            role: $role,
            sections: $this->catalog->sections(),
            grantable: $grantable,
            templates: $templates,
            can: $can,
            readOnlyReason: $readOnlyReason,
        ));
    }

    private function abilities(User $actor, Role $role): RoleAbilitiesData
    {
        return new RoleAbilitiesData(
            update: $actor->can('update', $role),
            delete: $actor->can('delete', $role),
            copy: $this->canCopy($actor, $role),
        );
    }

    /**
     * Every screen of this controller needs `roles.manage`, which also lets
     * the actor create roles.
     */
    private function canCopy(User $actor, Role $role): bool
    {
        return $this->grantGuard->covers($actor, $this->catalog->of($role));
    }

    private function label(Role $role): string
    {
        return RoleLabel::of($role->name);
    }
}
