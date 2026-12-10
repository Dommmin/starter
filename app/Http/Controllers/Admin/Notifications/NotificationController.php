<?php

namespace App\Http\Controllers\Admin\Notifications;

use App\Actions\Notifications\BuildNotificationCenter;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Repositories\Notifications\PanelNotificationRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * JSON of the bell in the admin topbar. Every account reaches only its own
 * entries; each change answers with the fresh list.
 */
class NotificationController extends Controller
{
    public function __construct(
        private readonly PanelNotificationRepository $notifications,
        private readonly BuildNotificationCenter $center,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return $this->respond($this->user($request));
    }

    public function read(Request $request, string $notification): JsonResponse
    {
        $user = $this->user($request);

        abort_unless($this->notifications->markRead($user, $notification), 404);

        return $this->respond($user);
    }

    public function readAll(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $this->notifications->markAllRead($user);

        return $this->respond($user);
    }

    public function destroyRead(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $this->notifications->deleteRead($user);

        return $this->respond($user);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    private function respond(User $user): JsonResponse
    {
        return response()->json($this->center->handle($user));
    }
}
