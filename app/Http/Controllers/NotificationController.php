<?php

namespace App\Http\Controllers;

use App\Http\Requests\Notification\ListNotificationsRequest;
use App\Http\Requests\Notification\MarkNotificationAsReadRequest;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class NotificationController extends Controller
{
    public function index(ListNotificationsRequest $request, NotificationService $notifications): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Notifications fetched successfully.',
            'data' => $notifications->list($request->user(), $request->validated()),
        ]);
    }

    public function unreadCount(Request $request, NotificationService $notifications): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Unread notification count fetched successfully.',
            'data' => ['unread_count' => $notifications->unreadCount($request->user())],
        ]);
    }

    public function markAsRead(MarkNotificationAsReadRequest $request, NotificationService $notifications): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Notification marked as read.',
            'data' => ['notification' => $notifications->markAsRead(
                $request->user(),
                $request->validated('notification_id'),
            )],
        ]);
    }
}
