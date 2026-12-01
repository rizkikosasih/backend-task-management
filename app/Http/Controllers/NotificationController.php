<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Http\Requests\Notification\IndexNotificationRequest;
use App\Http\Resources\NotificationResource;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function __construct(
        protected NotificationService $notificationService,
    ) {}

    public function index(IndexNotificationRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $result = $this->notificationService->getNotifications($user, $request->validated());

        return ApiResponse::cursorPaginated(
            paginator: $result['paginator'],
            resource: NotificationResource::class,
            message: 'Notifications retrieved successfully',
            extraMeta: [
                'unread_count' => $result['unread_count'],
            ],
        );
    }

    public function markAsRead(Request $request, string $notification): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $record = $this->notificationService->markAsRead($user, $notification);

        return ApiResponse::success(
            new NotificationResource($record),
            'Notification marked as read',
        );
    }

    public function markAllAsRead(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $markedCount = $this->notificationService->markAllAsRead($user);

        return ApiResponse::success(
            ['marked_count' => $markedCount],
            'All notifications marked as read',
        );
    }
}
