<?php

namespace App\Http\Controllers\Admin;

use App\Data\Admin\Users\RoleOptionData;
use App\Http\Controllers\Controller;
use App\Http\Requests\ListAdminUsersRequest;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;

class UserIndexController extends Controller
{
    /**
     * Display a searchable, sortable, filtered, paginated list of platform
     * users with their role.
     */
    public function index(ListAdminUsersRequest $request): Response
    {
        $listQuery = $request->listQuery();
        $validated = $request->validated();

        $paginator = $listQuery->paginate(User::query()->with(['permissions', 'roles.permissions']), $validated);

        /** @var User $actor */
        $actor = $request->user();

        return Inertia::render('admin/users/index', [
            ...$listQuery->payload(
                $paginator,
                fn (User $user): array => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->panelRoleName(),
                    'roleLabel' => $user->roleLabel,
                    'verified' => $user->email_verified_at !== null,
                    'isSelf' => $actor->is($user),
                    'createdAt' => $user->created_at?->toIso8601String(),
                    'can' => [
                        'update' => $actor->can('update', $user),
                        'delete' => $actor->can('delete', $user),
                    ],
                ],
                $validated,
            ),
            'roleOptions' => array_map(RoleOptionData::named(...), $request->roleNames()),
            'can' => [
                'create' => $actor->can('create', User::class),
            ],
        ]);
    }
}
