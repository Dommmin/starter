<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\SaveDashboardLayout;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateDashboardLayoutRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The signed-in user's own dashboard layout.
 */
class DashboardLayoutController extends Controller
{
    public function update(UpdateDashboardLayoutRequest $request, SaveDashboardLayout $save): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var list<array{id: string, visible: bool, range?: int|null}> $layout */
        $layout = $request->validated('layout');
        $save->handle($user, $layout);

        return back();
    }

    public function destroy(Request $request, SaveDashboardLayout $save): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $save->reset($user);

        return back();
    }
}
